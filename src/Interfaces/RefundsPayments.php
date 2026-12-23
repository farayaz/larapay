<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\Payment;

interface RefundsPayments
{
    public function refund(Payment $payment, int $amount, string $operationId, ?string $otp = null, ?Order $order = null): AdjustmentResult;
}
