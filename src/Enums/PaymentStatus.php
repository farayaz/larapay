<?php

namespace Farayaz\Larapay\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Settled = 'settled';
    case Failed = 'failed';
    case Reverted = 'reverted';
    case Canceled = 'canceled';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';
    case Unknown = 'unknown';
}
