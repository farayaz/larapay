<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\Payment;

interface ConfirmsRefunds
{
    public function confirmRefund(Payment $payment, AdjustmentResult $refund, ?Order $order = null): AdjustmentResult;
}
