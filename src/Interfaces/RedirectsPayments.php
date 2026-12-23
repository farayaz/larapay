<?php

namespace Farayaz\Larapay\Interfaces;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

interface RedirectsPayments
{
    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): View|RedirectResponse;
}
