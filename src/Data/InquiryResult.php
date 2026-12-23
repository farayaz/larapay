<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Enums\PaymentStatus;

final readonly class InquiryResult
{
    public function __construct(
        public PaymentStatus $status,
        public ?int $amount,
        public string $rawStatus,
        public ?string $referenceId = null,
    ) {}
}
