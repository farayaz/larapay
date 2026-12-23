<?php

namespace Farayaz\Larapay\Enums;

enum Capability: string
{
    case Eligibility = 'eligibility';
    case Request = 'request';
    case Verify = 'verify';
    case Redirect = 'redirect';
    case OrderPayment = 'order_payment';
    case Cancel = 'cancel';
    case CancelItems = 'cancel_items';
    case UpdateOrder = 'update_order';
    case Refund = 'refund';
    case PartialRefund = 'partial_refund';
    case RefundOtp = 'refund_otp';
    case ConfirmRefund = 'confirm_refund';
    case Inquiry = 'inquiry';
    case Settle = 'settle';
    case Revert = 'revert';
    case BulkCheck = 'bulk_check';
    case TransactionList = 'transaction_list';
}
