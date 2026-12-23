<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Enums\OperationStatus;
use Farayaz\Larapay\Enums\PaymentStatus;

final readonly class AdjustmentResult
{
    public function __construct(
        public string $operationId,
        public OperationStatus $status,
        public int $amount,
        public ?string $referenceId = null,
        public ?Payment $payment = null,
        public ?string $sourceReferenceId = null,
        public ?Order $proposedOrder = null,
        public bool $confirmationSent = false,
    ) {}

    public static function success(string $operationId, Payment $previous, ?Order $order, int $amount, ?string $referenceId, PaymentStatus $finalStatus = PaymentStatus::Refunded): self
    {
        $remaining = $previous->amount - $amount;

        return new self($operationId, OperationStatus::Succeeded, $amount, $referenceId, new Payment($previous->transaction, $remaining, $order, $remaining ? PaymentStatus::PartiallyRefunded : $finalStatus, $previous->customer));
    }
}
