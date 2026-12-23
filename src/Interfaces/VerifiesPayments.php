<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;

interface VerifiesPayments
{
    public function verify(VerifyRequest $request): VerifyResult;
}
