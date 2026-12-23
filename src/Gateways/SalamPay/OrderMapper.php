<?php

namespace Farayaz\Larapay\Gateways\SalamPay;

use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\OrderItem;
use Farayaz\Larapay\Exceptions\InvalidOrderException;

final class OrderMapper
{
    public static function map(Order $order): array
    {
        if ($order->discount || $order->externalSourceAmount) {
            throw new InvalidOrderException('Unsupported SalamPay discount or external payment.');
        }
        foreach ($order->carts as $cart) {
            if ($cart->total !== array_sum(array_map(fn ($line) => $line->price * $line->quantity, $cart->items))) {
                throw new InvalidOrderException('Unsupported SalamPay cart charges.');
            }
        }

        return array_map(function (OrderItem $item) {
            $category = $item->category ?? throw new InvalidOrderException('Missing SalamPay category.');

            return ['id' => $item->id, 'title' => $item->name, 'unit_price' => $item->price, 'quantity' => $item->quantity, 'category' => ['id' => $category->id, 'title' => $category->name]];
        }, $order->items);
    }
}
