<?php

namespace Farayaz\Larapay\Enums;

enum OperationStatus: string
{
    case Pending = 'pending';
    case RequiresConfirmation = 'requires_confirmation';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Unknown = 'unknown';
}
