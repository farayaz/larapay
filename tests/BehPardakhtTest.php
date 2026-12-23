<?php

namespace Farayaz\Larapay\Tests;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Gateways\BehPardakht\BehPardakht;
use Farayaz\Larapay\PaymentGateway;
use Orchestra\Testbench\TestCase;

final class BehPardakhtTest extends TestCase
{
    private function driver(): BehPardakht
    {
        return new class(['terminal_id' => 1, 'username' => 'test', 'password' => 'secret', 'is_credit' => false]) extends BehPardakht
        {
            public array $calls = [];

            public int $verifyCode = 0;

            protected function soapClient(): object
            {
                return $this;
            }

            public function bpPayRequest(array $data): object
            {
                $this->calls[] = 'pay';

                return (object) ['return' => '0,test-token'];
            }

            public function bpVerifyRequest(array $data): object
            {
                $this->calls[] = 'verify';

                return (object) ['return' => $this->verifyCode];
            }

            public function bpSettleRequest(array $data): object
            {
                $this->calls[] = 'settle';

                return (object) ['return' => 0];
            }
        };
    }

    private function verification(string $token): VerifyRequest
    {
        return new VerifyRequest(new TransactionIdentity(7, $token), 100000, [
            'ResCode' => '0', 'RefId' => 'test-token', 'SaleReferenceId' => '1234',
        ]);
    }

    public function test_verifies_before_settlement(): void
    {
        $driver = $this->driver();
        $gateway = new PaymentGateway($driver);
        $result = $gateway->request(new PaymentRequest(7, 100000, 'https://shop.example/callback'));
        $receipt = $gateway->verify($this->verification($result->token));
        $this->assertSame('1234', $receipt->referenceId);
        $this->assertSame(['pay', 'verify', 'settle'], $driver->calls);
    }

    public function test_rejected_verification_does_not_settle(): void
    {
        $driver = $this->driver();
        $driver->verifyCode = 42;
        $this->expectException(LarapayException::class);
        try {
            (new PaymentGateway($driver))->verify($this->verification('test-token'));
        } finally {
            $this->assertSame(['verify'], $driver->calls);
        }
    }
}
