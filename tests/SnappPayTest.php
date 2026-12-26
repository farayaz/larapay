<?php

namespace Farayaz\Larapay\Tests;

use Farayaz\Larapay\Data\CancelItem;
use Farayaz\Larapay\Data\Cart;
use Farayaz\Larapay\Data\Category;
use Farayaz\Larapay\Data\Customer;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\OrderItem;
use Farayaz\Larapay\Data\Payment;
use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Enums\Capability;
use Farayaz\Larapay\Enums\OperationStatus;
use Farayaz\Larapay\Enums\PaymentStatus;
use Farayaz\Larapay\Exceptions\InvalidOrderException;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Exceptions\UnsupportedOperationException;
use Farayaz\Larapay\Larapay;
use Farayaz\Larapay\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class SnappPayTest extends TestCase
{
    private const API = 'api.snapppay.ir/api/online/payment/v1/';

    private function gateway(string $merchant = 'one'): PaymentGateway
    {
        return (new Larapay)->gateway('SnappPay', ['username' => $merchant, 'password' => 'secret', 'client_id' => 'client', 'client_secret' => 'secret']);
    }

    private function fake(array $responses): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.snapppay.ir/api/online/v1/oauth/token' => Http::response(['access_token' => 'access', 'expires_in' => 300])] + $responses);
    }

    private function ok(array $response = ['transactionId' => '42']): array
    {
        return ['successful' => true, 'response' => $response];
    }

    private function payment(): Payment
    {
        $category = new Category(4, 'shoes');

        return new Payment(new TransactionIdentity(42, 'token'), 400, new Order(90, [
            new OrderItem(10, 'shoe', 100, 3, $category, productId: 5),
            new OrderItem(20, 'other', 50, 2, $category, productId: 5),
        ]));
    }

    public function test_sandbox_uses_the_test_api_and_redirects_to_the_full_provider_url(): void
    {
        $url = 'https://payment.snapppay.dev?paymentToken=sample&venture=sample-venture&vtr=sample-vtr&adsTrackingId=sample-tracking';
        Http::preventStrayRequests();
        Http::fake([
            'api.snapppay.dev/api/online/v1/oauth/token' => Http::response(['access_token' => 'access', 'expires_in' => 300]),
            'api.snapppay.dev/api/online/offer/v1/eligible*' => Http::response($this->ok(['eligible' => true])),
            'api.snapppay.dev/api/online/payment/v1/token' => Http::response($this->ok(['paymentToken' => 'sample', 'paymentPageUrl' => $url])),
        ]);
        $gateway = (new Larapay)->gateway('SnappPay', [
            'username' => 'one',
            'password' => 'secret',
            'client_id' => 'client',
            'client_secret' => 'secret',
            'sandbox' => true,
        ]);

        $result = $gateway->request(new PaymentRequest(42, 400, 'https://merchant.test/return', new Customer('09120000000'), $this->payment()->order));

        $this->assertSame('sample', $result->token);
        $this->assertSame($url, $result->paymentUrl);
        $this->assertSame($url, $gateway->redirect(42, $result->token, 'https://merchant.test/return', $result->paymentUrl)->getTargetUrl());
        $this->assertSame($url, $result->redirect()->getTargetUrl());
        Http::assertSentCount(3);
    }

    public function test_request_maps_multiple_carts_and_redirects_to_the_provider_url(): void
    {
        $url = 'https://payment.snapppay.ir/pay?id=example';
        $this->fake([
            'api.snapppay.ir/api/online/offer/v1/eligible*' => Http::response($this->ok(['eligible' => true])),
            self::API . 'token' => Http::response($this->ok(['paymentToken' => 'p', 'paymentPageUrl' => $url])),
        ]);
        $lines = $this->payment()->order->items;
        $order = new Order(90, carts: [
            new Cart(1, [$lines[0]], shipping: 50, tax: 20, isTaxIncluded: true),
            new Cart(2, [$lines[1]], shipping: 40, tax: 10, isShipmentIncluded: true),
        ], discount: 15, externalSourceAmount: 5);
        $this->assertSame(440, $order->amount);
        $result = $this->gateway()->request(new PaymentRequest(42, 440, 'https://merchant.test/return', new Customer('09120000000'), $order));
        $this->assertSame('p', $result->token);
        $this->assertSame($url, $result->redirect()->getTargetUrl());
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/payment/v1/token') && $r->hasHeader('Authorization', 'Bearer access')
        && $r['amount'] === 440 && $r['mobile'] === '+989120000000' && $r['discountAmount'] === 15 && $r['externalSourceAmount'] === 5
        && $r['cartList'][0]['totalAmount'] === 350 && $r['cartList'][1]['totalAmount'] === 110
        && $r['cartList'][0]['cartItems'][0] === ['id' => 10, 'name' => 'shoe', 'count' => 3, 'amount' => 100, 'category' => 'shoes', 'commissionType' => 100]);
        Http::assertSentCount(3);
    }

    public function test_partial_returns_send_the_remaining_order_and_last_line_uses_cancel(): void
    {
        $this->fake([self::API . 'update' => Http::response($this->ok()), self::API . 'cancel' => Http::response($this->ok())]);
        $gateway = $this->gateway();
        $before = $this->payment();
        $first = $gateway->cancelItems($before, [new CancelItem(10, 1)], 'a');
        $this->assertSame(100, $first->amount);
        $this->assertSame(300, $first->payment->amount);
        $this->assertSame(3, $before->order->items[0]->quantity);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $first->payment->status);
        $second = $gateway->cancelItems($first->payment, [new CancelItem(20)], 'b');
        $final = $gateway->cancelItems($second->payment, [new CancelItem(10, 2)], 'c');
        $this->assertSame(200, $final->amount);
        $this->assertSame(0, $final->payment->amount);
        $this->assertSame(PaymentStatus::Canceled, $final->payment->status);
        $calls = Http::recorded()->pluck(0);
        $this->assertSame(300, $calls[1]['amount']);
        $this->assertSame([2, 2], array_column($calls[1]['cartList'][0]['cartItems'], 'count'));
        $this->assertSame([10], array_column($calls[2]['cartList'][0]['cartItems'], 'id'));
        $this->assertSame(200, $calls[2]['amount']);
        $this->assertSame(['paymentToken' => 'token'], $calls[3]->data());
        Http::assertSentCount(4);
    }

    public static function invalidChanges(): array
    {
        return [['unknown'], ['empty'], ['duplicate'], ['excess'], ['mismatch'], ['missing order'], ['missing category'], ['higher'], ['zero'], ['negative'], ['discount'], ['increased quantity'], ['reverted']];
    }

    #[DataProvider('invalidChanges')]
    public function test_invalid_changes_are_rejected_before_io(string $case): void
    {
        Http::preventStrayRequests();
        $g = $this->gateway();
        $p = $this->payment();
        $this->expectException(InvalidOrderException::class);
        try {
            match ($case) {
                'unknown' => $g->cancelItems($p, [new CancelItem(999)], 'a'),
                'empty' => $g->cancelItems($p, [], 'a'),
                'duplicate' => $g->cancelItems($p, [new CancelItem(10), new CancelItem('10')], 'a'),
                'excess' => $g->cancelItems($p, [new CancelItem(10, 4)], 'a'),
                'mismatch' => new PaymentRequest(42, 399, 'url', order: $p->order),
                'missing order' => $g->request(new PaymentRequest(42, 400, 'url')),
                'missing category' => $g->request(new PaymentRequest(42, 400, 'url', order: new Order(1, [new OrderItem(1, 'test', 400, 1)]))),
                'higher' => $g->updateOrder($p, $p->order, 'a'),
                'zero' => new CancelItem(10, 0),
                'negative' => new OrderItem(10, 'shoe', -1, 2),
                'discount' => (new Order(90, $p->order->items, discount: 20))->without([new CancelItem(10, 1)]),
                'increased quantity' => $g->updateOrder($p, new Order(90, [$p->order->items[1]->withQuantity(3)]), 'a'),
                'reverted' => $g->cancel(new Payment($p->transaction, 400, status: PaymentStatus::Reverted), 'a'),
            };
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_explicit_recalculation_uses_net_difference(): void
    {
        $this->fake([self::API . 'update' => Http::response($this->ok())]);
        $p = $this->payment();
        $payment = new Payment($p->transaction, 360, new Order(90, $p->order->items, discount: 40));
        $new = new Order(90, [$p->order->items[0]], discount: 30);
        $result = $this->gateway()->updateOrder($payment, $new, 'update');
        $this->assertSame(90, $result->amount);
        $this->assertSame(270, $result->payment->amount);
    }

    public function test_uncertain_cancel_is_not_replayed_or_applied(): void
    {
        $this->fake([self::API . 'cancel' => Http::failedConnection()]);
        $result = $this->gateway()->cancel($this->payment(), 'unknown');
        $this->assertSame(OperationStatus::Unknown, $result->status);
        $this->assertNull($result->payment);
    }

    public function test_provider_rejection_preserves_the_error_code(): void
    {
        $this->fake([self::API . 'update' => Http::response(['successful' => false, 'errorData' => ['errorCode' => 1078, 'message' => 'discount']], 400)]);
        $this->expectException(LarapayException::class);
        $this->expectExceptionCode(1078);
        $this->gateway()->cancelItems($this->payment(), [new CancelItem(10)], 'a');
    }

    public function test_verify_and_settle_reconcile_timeouts_before_retrying(): void
    {
        $this->fake([
            self::API . 'verify' => Http::response([], 504),
            self::API . 'settle' => Http::response(['successful' => false]),
            self::API . 'status*' => Http::sequence()->push($this->ok(['transactionId' => '42', 'status' => 'VERIFY', 'amount' => 400]))->push($this->ok(['transactionId' => '42', 'status' => 'SETTLE', 'amount' => 400])),
        ]);
        $receipt = $this->gateway()->verify(new VerifyRequest($this->payment()->transaction, 400, ['transactionId' => '42', 'state' => 'OK', 'amount' => '400']));
        $this->assertSame(PaymentStatus::Settled, $receipt->status);
        Http::assertSentCount(5);
    }

    public function test_manual_verification_can_be_reverted_before_settlement(): void
    {
        $this->fake([self::API . 'verify' => Http::response($this->ok()), self::API . 'revert' => Http::response($this->ok())]);
        $g = $this->gateway();
        $identity = $this->payment()->transaction;
        $receipt = $g->verify(new VerifyRequest($identity, 400, ['transactionId' => 42, 'state' => 'OK', 'amount' => 400], autoSettle: false));
        $this->assertSame(PaymentStatus::Verified, $receipt->status);
        $result = $g->revert(new Payment($identity, 400, status: $receipt->status), 'a');
        $this->assertSame(PaymentStatus::Reverted, $result->payment->status);
        Http::assertSentCount(3);
    }

    public function test_merchants_never_share_credentials(): void
    {
        $this->fake([self::API . 'cancel' => Http::response($this->ok())]);
        foreach (['one', 'two'] as $name) {
            $this->gateway($name)->cancel($this->payment(), $name);
        }
        Http::assertSentCount(4);
    }

    public function test_rejects_amount_only_refund_without_network_call(): void
    {
        Http::preventStrayRequests();
        $g = $this->gateway();
        $this->assertFalse($g->supports(Capability::PartialRefund));
        $this->expectException(UnsupportedOperationException::class);
        $g->refund($this->payment(), 100, 'a');
    }

    public function test_invalid_callback_does_not_verify(): void
    {
        Http::preventStrayRequests();
        $this->expectException(LarapayException::class);
        try {
            $this->gateway()->verify(new VerifyRequest($this->payment()->transaction, 400, ['transactionId' => 42, 'state' => 'OK', 'amount' => 401]));
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_eligibility_exposes_dynamic_text(): void
    {
        $this->fake(['api.snapppay.ir/api/online/offer/v1/eligible*' => Http::response($this->ok(['eligible' => false, 'title_message' => 'Offer', 'description' => 'Unavailable']))]);
        $offer = $this->gateway()->eligibility(100);
        $this->assertFalse($offer->eligible);
        $this->assertSame('Offer', $offer->title);
        $this->assertSame('Unavailable', $offer->description);
    }
}
