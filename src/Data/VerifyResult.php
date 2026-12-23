<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Enums\PaymentStatus;

final readonly class VerifyResult
{
    public function __construct(
        public string $result,
        public ?string $card,
        public ?string $trackingCode,
        public ?string $referenceId,
        public int $fee,
        public PaymentStatus $status = PaymentStatus::Settled,
    ) {}
}
