<?php

namespace Farayaz\Larapay\Tests;

use Farayaz\Larapay\Data\Category;
use Farayaz\Larapay\Data\Customer;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\OrderItem;
use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Larapay;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;

final class OrderMappingTest extends TestCase
{
    public function test_salam_pay_and_vibe_use_the_same_real_order(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'salam-pay-api.basalam.com/public-api/v1/sessions' => Http::response(['url' => 'https://salam-pay-api.basalam.com/continue']),
            'credit.vibe.ir/merchants/api/v1/orders/' => Http::response(['payment_url' => 'https://vibe.ir/checkout']),
            'credit.vibe.ir/cpg-custom/api/v1/orders/' => Http::response(['status' => true, 'token' => 'token']),
            'credit.vibe.ir/cpg-custom/api/v1/orders/inquiry' => Http::response(['status' => true, 'data' => ['charge' => 1000]]),
        ]);
        $request = new PaymentRequest(12, 300, 'https://shop.example/callback', new Customer('09120000000', '0012345678'), new Order(44, [
            new OrderItem(9, 'shirt', 100, 3, new Category(123, 'clothes')),
        ]));
        $manager = new Larapay;
        $manager->gateway('SalamPay', ['client_secret' => 'test'])->request($request);
        foreach (['Vibe', 'VibeCustom'] as $name) {
            $manager->gateway($name, ['api_key' => 'test'])->request($request);
        }
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sessions') && $r['items'] === [
            ['id' => 9, 'title' => 'shirt', 'unit_price' => 100, 'quantity' => 3, 'category' => ['id' => 123, 'title' => 'clothes']],
        ]);
        foreach (['merchants', 'cpg-custom'] as $service) {
            Http::assertSent(fn (Request $r) => str_ends_with($r->url(), "/$service/api/v1/orders/") && $r['data']['items'] === [
                ['id' => '9', 'name' => 'shirt', 'price' => 100, 'quantity' => 3, 'discount' => 0],
            ]);
        }
        Http::assertSentCount(4);
    }
}
