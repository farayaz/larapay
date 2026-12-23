<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\Payment;

interface SendsRefundOtp
{
    public function sendRefundOtp(Payment $payment): void;
}
