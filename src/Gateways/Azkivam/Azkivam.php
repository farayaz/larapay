<?php

namespace Farayaz\Larapay\Gateways\Azkivam;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Gateways\GatewayAbstract;
use Farayaz\Larapay\Interfaces\CreatesPayments;
use Farayaz\Larapay\Interfaces\Gateway;
use Farayaz\Larapay\Interfaces\RedirectsPayments;
use Farayaz\Larapay\Interfaces\VerifiesPayments;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;

class Azkivam extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://api.azkivam.com';

    protected $statuses = [
        '0' => 'ازکی‌وام: Request finished successfully',
        '1' => 'ازکی‌وام: خطای داخلی اتفاق افتاده است.',
        '12' => 'ازکی‌وام: فروشگاه فعال نیست.',
        '13' => 'ازکی‌وام: شماره موبایل معتبر نیست.',
        '15' => 'ازکی‌وام: Access Denied',
        '16' => 'ازکی‌وام: Transaction already reversed',
        '17' => 'ازکی‌وام: Ticket Expired',
        '18' => 'ازکی‌وام: Signature Invalid',
        '19' => 'ازکی‌وام: Ticket unpayable',
        '2' => 'ازکی‌وام: Resource Not Found',
        '20' => 'ازکی‌وام: شماره موبایل مشتری با ثبت نام شده در درگاه ازکی‌وام یکسان نیست.',
        '21' => 'ازکی‌وام: اعتبار کافی نیست.',
        '28' => 'ازکی‌وام: تراکنش قابل تأیید نیست.',
        '32' => 'ازکی‌وام: Invalid Invoice Data',
        '33' => 'ازکی‌وام: Contract is not started',
        '34' => 'ازکی‌وام: Contract is expired',
        '4' => 'ازکی‌وام: Malformed Data',
        '44' => 'ازکی‌وام: Validation exception',
        '5' => 'ازکی‌وام: Data Not Found',
        '51' => 'ازکی‌وام: Request data is not valid',
        '59' => 'ازکی‌وام: Transaction not reversible',
        '60' => 'ازکی‌وام: Transaction must be in verified state',
    ];

    protected $requirements = ['merchant_id', 'api_key'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $params = [
            'amount' => $amount,
            'redirect_uri' => $callbackUrl,
            'fallback_uri' => $callbackUrl,
            'provider_id' => $id,
            'mobile_number' => $mobile,
            'merchant_id' => $this->config['merchant_id'],
            'items' => [],
        ];
        $result = $this->_request('/payment/purchase', $params);

        return new PaymentResult(
            token: $result['result']['ticket_id'],
            fee: 0,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to('https://panel.azkivam.com/payment/?ticketId=' . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'status' => null,
        ];
        $params = array_merge($default, $params);
        if ($params['status'] != 'Done') {
            throw new LarapayException($this->translateStatus($params['status']));
        }

        $params = [
            'ticket_id' => $token,
        ];
        $this->_request('/payment/verify', $params);

        return new VerifyResult(
            fee: 0,
            card: null,
            result: 'Done',
            referenceId: null,
            trackingCode: $token,
        );
    }

    private function _request(string $url, array $data)
    {
        $plain = $url . '#' . time() . '#POST#' . $this->config['api_key'];
        $signature = bin2hex(@openssl_encrypt($plain, 'AES-256-CBC', hex2bin($this->config['api_key']), OPENSSL_RAW_DATA));

        try {
            $result = Http::timeout(10)
                ->withHeaders([
                    'Signature' => $signature,
                    'MerchantId' => $this->config['merchant_id'],
                ])
                ->post($this->url . $url, $data)
                ->json();
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }

        if ($result['rsCode'] != '0') {
            throw new LarapayException($this->translateStatus($result['rsCode']));
        }

        return $result;
    }
}
