<?php

namespace Farayaz\Larapay\Gateways\SnappPay;

use Farayaz\Larapay\Data\Cart;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\OrderItem;
use Farayaz\Larapay\Exceptions\InvalidOrderException;

final class OrderMapper
{
    public static function map(Order $order): array
    {
        return [
            'amount' => $order->amount,
            'discountAmount' => $order->discount,
            'externalSourceAmount' => $order->externalSourceAmount,
            'cartList' => array_map(fn (Cart $cart) => [
                'cartId' => $cart->id,
                'totalAmount' => $cart->total,
                'shippingAmount' => $cart->shipping,
                'taxAmount' => $cart->tax,
                'isShipmentIncluded' => $cart->isShipmentIncluded,
                'isTaxIncluded' => $cart->isTaxIncluded,
                'cartItems' => array_map(self::item(...), $cart->items),
            ], $order->carts),
        ];
    }

    private static function item(OrderItem $item): array
    {
        if (trim($item->category?->name ?? '') === '') {
            throw new InvalidOrderException('SnappPay requires an item category.');
        }

        return ['id' => $item->id, 'name' => $item->name, 'count' => $item->quantity, 'amount' => $item->price, 'category' => $item->category->name, 'commissionType' => $item->commissionType];
    }
}
