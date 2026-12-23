<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\Payment;

interface UpdatesOrders
{
    public function updateOrder(Payment $payment, Order $order, string $operationId): AdjustmentResult;
}
