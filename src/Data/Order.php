<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Exceptions\InvalidOrderException;

final readonly class Order
{
    /** @var list<Cart> */
    public array $carts;

    /** @var list<OrderItem> */
    public array $items;

    public int $amount;

    /**
     * @param  list<OrderItem>  $items
     * @param  list<Cart>  $carts
     */
    public function __construct(
        public int|string $id,
        array $items = [],
        array $carts = [],
        public int $discount = 0,
        public int $externalSourceAmount = 0,
    ) {
        if (trim((string) $id) === '' || ($items && $carts) || ! array_is_list($carts) || $discount < 0 || $externalSourceAmount < 0) {
            throw new InvalidOrderException('Invalid order.');
        }
        $this->carts = $carts ?: [new Cart($id, $items)];
        $total = 0;
        $lines = $seen = [];
        foreach ($this->carts as $cart) {
            if (! $cart instanceof Cart || isset($seen[$cart->id])) {
                throw new InvalidOrderException('Invalid or duplicate cart.');
            }
            $seen[$cart->id] = true;
            $total += $cart->total;
            foreach ($cart->items as $line) {
                if (isset($lines[$line->id])) {
                    throw new InvalidOrderException('Duplicate line ID.');
                }
                $lines[$line->id] = $line;
            }
        }
        $this->items = array_values($lines);
        $amount = $total - $discount - $externalSourceAmount;
        if (! is_int($amount) || $amount <= 0) {
            throw new InvalidOrderException('Invalid payable amount.');
        }
        $this->amount = $amount;
    }

    /** @param list<CancelItem> $items */
    public function without(array $items): ?self
    {
        $changes = [];
        foreach ($items as $change) {
            if (! $change instanceof CancelItem || isset($changes[$change->id])) {
                throw new InvalidOrderException('Invalid or duplicate cancellation.');
            }
            $changes[$change->id] = $change;
        }
        if (! $changes) {
            throw new InvalidOrderException('No items selected.');
        }
        $carts = [];
        $complex = $this->discount || $this->externalSourceAmount;
        foreach ($this->carts as $cart) {
            $remaining = [];
            $complex = $complex || $cart->shipping || $cart->tax;
            foreach ($cart->items as $line) {
                if (! isset($changes[$line->id])) {
                    $remaining[] = $line;

                    continue;
                }
                $count = $line->quantity - ($changes[$line->id]->quantity ?? $line->quantity);
                unset($changes[$line->id]);
                if ($count < 0) {
                    throw new InvalidOrderException('Cancellation exceeds remaining quantity.');
                }
                if ($count > 0) {
                    $remaining[] = $line->withQuantity($count);
                }
            }
            if ($remaining) {
                $carts[] = new Cart($cart->id, $remaining, 0, 0, $cart->isShipmentIncluded, $cart->isTaxIncluded);
            }
        }
        if ($changes) {
            throw new InvalidOrderException('Unknown order line.');
        }
        if (! $carts) {
            return null;
        }
        if ($complex) {
            throw new InvalidOrderException('Supply a recalculated order using updateOrder().');
        }

        return new self($this->id, carts: $carts);
    }

    public function assertReductionOf(self $previous): void
    {
        if ((string) $this->id !== (string) $previous->id || $this->amount >= $previous->amount) {
            throw new InvalidOrderException('Expected a lower total for the same order.');
        }
        $old = [];
        foreach ($previous->carts as $cart) {
            foreach ($cart->items as $line) {
                $old[$cart->id][$line->id] = $line;
            }
        }
        foreach ($this->carts as $cart) {
            foreach ($cart->items as $line) {
                $original = $old[$cart->id][$line->id] ?? null;
                if (! $original || $line->quantity > $original->quantity || $line->price !== $original->price || $line->productId !== $original->productId
                    || $line->category != $original->category || $line->commissionType !== $original->commissionType || $line->name !== $original->name) {
                    throw new InvalidOrderException('Invalid order line change.');
                }
            }
        }
    }
}
