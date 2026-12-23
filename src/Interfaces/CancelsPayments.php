<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Payment;

interface CancelsPayments
{
    public function cancel(Payment $payment, string $operationId): AdjustmentResult;
}
