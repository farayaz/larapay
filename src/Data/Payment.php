<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Enums\PaymentStatus;
use Farayaz\Larapay\Exceptions\InvalidOrderException;

final readonly class Payment
{
    public function __construct(
        public TransactionIdentity $transaction,
        public int $amount,
        public ?Order $order = null,
        public PaymentStatus $status = PaymentStatus::Settled,
        public ?Customer $customer = null,
    ) {
        if ($amount < 0 || ($order && $amount !== $order->amount)) {
            throw new InvalidOrderException('Payment balance does not match order.');
        }
    }
}
