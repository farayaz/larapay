<?php

namespace Farayaz\Larapay\Tests;

use Farayaz\Larapay\Data\CancelItem;
use Farayaz\Larapay\Data\Customer;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\OrderItem;
use Farayaz\Larapay\Data\Payment;
use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Enums\OperationStatus;
use Farayaz\Larapay\Enums\PaymentStatus;
use Farayaz\Larapay\Exceptions\InvalidOrderException;
use Farayaz\Larapay\Larapay;
use Farayaz\Larapay\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;

final class JetPayTest extends TestCase
{
    private const BASE = 'jetpay.mybajet.ir/api/v1/credit-consumption/';

    private function payment(): Payment
    {
        return new Payment(new TransactionIdentity(12, 'token', 'ref'), 300, new Order(92, [new OrderItem(7, 'item', 100, 3)]), customer: new Customer(nationalId: '0012345678'));
    }

    private function gateway(): PaymentGateway
    {
        return (new Larapay)->gateway('JetPay', ['username' => 'user', 'password' => 'secret', 'terminal_id' => 'test', 'credit_id' => 'credit']);
    }

    private function success(array $result): array
    {
        return ['success' => true, 'result' => $result];
    }

    public function test_returns_only_the_difference_and_waits_for_confirmed_refund(): void
    {
        Http::preventStrayRequests();
        $steps = [
            ['step' => 'PURCHASE', 'status' => 'COMPLETED', 'amount' => '300.00'],
            ['step' => 'CONFIRM', 'status' => 'CONFIRMED', 'amount' => '300.00'],
            ['step' => 'REFUND', 'status' => 'REFUNDED', 'amount' => '100.00'],
        ];
        $confirmed = [...$steps, ['step' => 'REFUND_CONFIRM', 'status' => 'CONFIRMED', 'amount' => '100.00']];
        Http::fake([
            self::BASE . 'token' => Http::response($this->success(['token' => 'auth'])),
            self::BASE . 'send-refund-otp' => Http::response($this->success(['success' => true])),
            self::BASE . 'refund' => Http::response($this->success(['transactionId' => 51, 'status' => 'PENDING'])),
            self::BASE . 'inquiry*' => Http::sequence()
                ->push($this->success([$steps]))->push($this->success([$steps]))
                ->push($this->success([$confirmed]))->push($this->success([$confirmed])),
            self::BASE . 'confirm-refund' => Http::response($this->success(['status' => 'PENDING'])),
        ]);
        $driver = $this->gateway();
        $payment = $this->payment();
        $driver->sendRefundOtp($payment);
        $refund = $driver->cancelItems($payment, [new CancelItem(7, 1)], 'return-3', '012345');
        $this->assertSame(OperationStatus::Pending, $refund->status);
        $this->assertSame('51', $refund->referenceId);
        $this->assertNull($refund->payment);
        $waiting = $driver->confirmRefund($payment, $refund);
        $this->assertTrue($waiting->confirmationSent);
        $again = $driver->confirmRefund($payment, $waiting);
        $this->assertSame(OperationStatus::Pending, $again->status);
        $final = $driver->confirmRefund($payment, $again);
        $this->assertSame(OperationStatus::Succeeded, $final->status);
        $this->assertSame(200, $final->payment->amount);
        $this->assertSame(2, $final->payment->order->items[0]->quantity);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $driver->inquiry($payment->transaction)->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/refund') && $r->data() === ['referenceNumber' => 'ref', 'amount' => 100, 'nationalCode' => '0012345678', 'otp' => '012345']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/confirm-refund') && $r['refundTransactionId'] === '51');
        Http::assertSentCount(8);
    }

    public function test_unrelated_refund_cannot_be_confirmed(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            self::BASE . 'token' => Http::response($this->success(['token' => 'auth'])),
            self::BASE . 'refund' => Http::response($this->success(['transactionId' => 75, 'status' => 'PENDING'])),
            self::BASE . 'inquiry*' => Http::response($this->success([[['step' => 'REFUND', 'transactionId' => 52, 'status' => 'REFUNDED', 'amount' => 100]]])),
        ]);
        $driver = $this->gateway();
        $payment = $this->payment();
        $result = $driver->confirmRefund($payment, $driver->refund($payment, 100, 'a'));
        $this->assertSame(OperationStatus::Unknown, $result->status);
        Http::assertSentCount(3);
    }

    public function test_cannot_refund_more_than_the_balance(): void
    {
        Http::preventStrayRequests();
        $this->expectException(InvalidOrderException::class);
        $this->gateway()->refund($this->payment(),301,'test');
    }
}
