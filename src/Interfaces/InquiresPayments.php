<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\InquiryResult;
use Farayaz\Larapay\Data\TransactionIdentity;

interface InquiresPayments
{
    public function inquiry(TransactionIdentity $transaction): InquiryResult;
}
