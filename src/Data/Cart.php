<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Exceptions\InvalidOrderException;

final readonly class Cart
{
    public int $total;

    /** @param list<OrderItem> $items */
    public function __construct(
        public int|string $id,
        public array $items,
        public int $shipping = 0,
        public int $tax = 0,
        public bool $isShipmentIncluded = false,
        public bool $isTaxIncluded = false,
    ) {
        if (trim((string) $id) === '' || ! $items || ! array_is_list($items) || $shipping < 0 || $tax < 0) {
            throw new InvalidOrderException('Invalid cart.');
        }
        $total = ($isShipmentIncluded ? 0 : $shipping) + ($isTaxIncluded ? 0 : $tax);
        foreach ($items as $item) {
            if (! $item instanceof OrderItem) {
                throw new InvalidOrderException('Expected OrderItem.');
            }
            $total += $item->price * $item->quantity;
        }
        if (! is_int($total)) {
            throw new InvalidOrderException('Cart total overflow.');
        }
        $this->total = $total;
    }
}
