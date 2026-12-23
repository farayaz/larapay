<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Exceptions\InvalidOrderException;

final readonly class OrderItem
{
    public function __construct(
        public int|string $id,
        public string $name,
        public int $price,
        public int $quantity,
        public ?Category $category = null,
        public int|string|null $productId = null,
        public int $commissionType = 100,
    ) {
        if (trim((string) $id) === '' || trim($name) === '' || $quantity < 1 || $price < 0 || ! is_int($price * $quantity) || $commissionType < 1) {
            throw new InvalidOrderException('Invalid order item.');
        }
    }

    public function withQuantity(int $quantity): self
    {
        return new self($this->id, $this->name, $this->price, $quantity, $this->category, $this->productId, $this->commissionType);
    }
}
