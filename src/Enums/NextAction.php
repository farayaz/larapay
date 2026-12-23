<?php

namespace Farayaz\Larapay\Enums;

enum NextAction: string
{
    case Redirect = 'redirect';
    case SubmitForm = 'submit_form';
    case EnterOtp = 'enter_otp';
    case None = 'none';
}
