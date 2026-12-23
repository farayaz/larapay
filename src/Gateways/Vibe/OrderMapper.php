<?php

namespace Farayaz\Larapay\Gateways\Vibe;

use Farayaz\Larapay\Data\OrderItem;
use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Exceptions\InvalidOrderException;

final class OrderMapper
{
    public static function map(PaymentRequest $request): array
    {
        $order = $request->order;
        $items = $order?->items ?? [new OrderItem(1, 'تراکنش', $request->amount, 1)];
        $tax = 0;
        if ($order) {
            if ($order->discount || $order->externalSourceAmount) {
                throw new InvalidOrderException('Unsupported Vibe order discount or external payment.');
            }
            foreach ($order->carts as $cart) {
                if ($cart->shipping || $cart->isTaxIncluded && $cart->tax) {
                    throw new InvalidOrderException('Unsupported Vibe shipping or inclusive tax.');
                }
                $tax += $cart->tax;
            }
        }

        return ['goods_amount' => $request->amount - $tax, 'tax' => $tax, 'items' => array_map(fn (OrderItem $item) => ['id' => (string) $item->id, 'name' => $item->name, 'price' => $item->price, 'quantity' => $item->quantity, 'discount' => 0], $items)];
    }
}
