<?php

namespace Farayaz\Larapay\Gateways\FanavaCard;

use Farayaz\Larapay\Gateways\Omidpay\Omidpay;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\View;

class FanavaCard extends Omidpay
{
    protected $url = 'https://fcp.shaparak.ir/ref-payment/RestServices/mts/';

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = 'https://fcp.shaparak.ir/_ipgw_/payment/';
        $fields = [
            'token' => $token,
            'language' => 'fa',
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }
}
