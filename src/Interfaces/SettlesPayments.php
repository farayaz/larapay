<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Data\VerifyResult;

interface SettlesPayments
{
    public function settle(TransactionIdentity $transaction): VerifyResult;
}
