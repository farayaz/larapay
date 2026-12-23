<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Exceptions\InvalidOrderException;

final readonly class CancelItem
{
    public function __construct(public int|string $id, public ?int $quantity = null)
    {
        if ($quantity !== null && $quantity < 1) {
            throw new InvalidOrderException('Quantity must be positive.');
        }
    }
}
