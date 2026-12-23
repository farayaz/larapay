<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Exceptions\InvalidOrderException;

final readonly class PaymentRequest
{
    public function __construct(
        public int|string $id,
        public int $amount,
        public string $callbackUrl,
        public ?Customer $customer = null,
        public ?Order $order = null,
        public array $allowedCards = [],
        public ?string $description = null,
    ) {
        if (trim((string) $id) === '' || $amount <= 0 || ($order && $amount !== $order->amount)) {
            throw new InvalidOrderException('Invalid payment ID or amount.');
        }
    }
}
