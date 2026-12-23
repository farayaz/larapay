<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Payment;

interface RevertsPayments
{
    public function revert(Payment $payment, string $operationId): AdjustmentResult;
}
