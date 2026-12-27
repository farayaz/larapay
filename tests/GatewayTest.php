<?php

namespace Farayaz\Larapay\Tests;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Enums\Capability;
use Farayaz\Larapay\Gateways\Test\Test;
use Farayaz\Larapay\Interfaces\CreatesPayments;
use Farayaz\Larapay\Interfaces\Gateway;
use Farayaz\Larapay\Interfaces\RedirectsPayments;
use Farayaz\Larapay\Interfaces\VerifiesPayments;
use Farayaz\Larapay\Larapay;
use Farayaz\Larapay\LarapayFacade;
use Farayaz\Larapay\LarapayServiceProvider;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;

final class GatewayTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [LarapayServiceProvider::class];
    }

    public function test_registered_gateway_selection_is_isolated_across_facade_calls(): void
    {
        LarapayFacade::extend('mock', Test::class);
        $first = LarapayFacade::gateway('mock');
        $second = LarapayFacade::gateway('ZarinPal', ['merchant_id' => 'm']);
        $this->assertTrue($first->supports(Capability::CancelItems));
        $this->assertFalse($second->supports(Capability::CancelItems));
        $this->assertTrue($this->app->make(Larapay::class)->gateway('mock')->supports(Capability::Cancel));
        $result = $first->request(new PaymentRequest(1, 10, 'https://test.example/callback'));
        $this->assertStringContainsString('https://test.example/callback', $result->redirect()->render());
    }

    public function test_gateway_requires_all_checkout_contracts(): void
    {
        $this->assertTrue(is_subclass_of(Gateway::class, CreatesPayments::class));
        $this->assertTrue(is_subclass_of(Gateway::class, RedirectsPayments::class));
        $this->assertTrue(is_subclass_of(Gateway::class, VerifiesPayments::class));
    }

    public function test_all_shipped_drivers_resolve_and_support_checkout(): void
    {
        $manager = new Larapay;
        foreach (glob(__DIR__ . '/../src/Gateways/*', GLOB_ONLYDIR) as $path) {
            $name = basename($path);
            $type = 'Farayaz\\Larapay\\Gateways\\' . $name . '\\' . $name;
            $keys = (new \ReflectionClass($type))->getDefaultProperties()['requirements'] ?? ['username', 'password', 'client_secret', 'client_id'];
            $gateway = $manager->gateway($name, array_fill_keys($keys, 'sample'));
            foreach ([Capability::Request, Capability::Verify, Capability::Redirect] as $cap) {
                $this->assertTrue($gateway->supports($cap), $name . ' ' . $cap->value);
            }
        }
    }

    public function test_zarinpal_checkout_uses_typed_results(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.zarinpal.com/pg/v4/payment/request.json' => Http::response(['data' => ['code' => 100, 'fee_type' => 'Merchant', 'fee' => 10, 'authority' => 'A001']]),
            'api.zarinpal.com/pg/v4/payment/verify.json' => Http::response(['data' => ['code' => 100, 'fee_type' => 'Merchant', 'fee' => 10, 'message' => 'ok', 'card_pan' => '1234', 'ref_id' => 456]]),
        ]);
        $gateway = (new Larapay)->gateway('ZarinPal', ['merchant_id' => 'merchant']);
        $result = $gateway->request(new PaymentRequest(7, 50000, 'https://shop.example/pay'));
        $this->assertSame('A001', $result->token);
        $this->assertSame('https://www.zarinpal.com/pg/StartPay/A001', $result->redirect()->getTargetUrl());
        $receipt = $gateway->verify(new VerifyRequest(new TransactionIdentity(7, $result->token), 50000, ['Authority' => 'A001', 'Status' => 'OK']));
        $this->assertSame('456', $receipt->referenceId);
        $this->assertSame(10, $receipt->fee);
        Http::assertSentCount(2);
    }
}
