<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;

interface CreatesPayments
{
    public function request(PaymentRequest $request): PaymentResult;
}
