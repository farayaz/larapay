<?php

namespace Farayaz\Larapay\Gateways\Omidpay;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Enums\NextAction;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Gateways\GatewayAbstract;
use Farayaz\Larapay\Interfaces\CreatesPayments;
use Farayaz\Larapay\Interfaces\Gateway;
use Farayaz\Larapay\Interfaces\RedirectsPayments;
use Farayaz\Larapay\Interfaces\VerifiesPayments;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;

class Omidpay extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://ref.omidpayment.ir/ref-payment/RestServices/mts/';

    protected $statuses = [
        'erAAS_InvalidUseridOrPass' => 'نام کاربری یا رمز عبور نامعتبر',
    ];

    protected $requirements = ['user_id', 'password'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'generateTokenWithNoSign/';
        $params = [
            'WSContext' => [
                'UserId' => $this->config['user_id'],
                'Password' => $this->config['password'],
            ],
            'TransType' => 'EN_GOODS',
            'ReserveNum' => $id,
            'MerchantId' => $this->config['user_id'],
            'Amount' => $amount . '',
            'RedirectUrl' => $callbackUrl,
        ];
        $result = $this->_request('post', $url, $params);

        return new PaymentResult(
            token: $result['Token'],
            fee: 0,
            nextAction: NextAction::SubmitForm,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = 'https://omid.shaparak.ir/_ipgw_/MainTemplate/payment/';
        $fields = [
            'token' => $token,
            'language' => 'fa',
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'State' => null,
            'token' => null,
            'RefNum' => null,
        ];
        $params = array_merge($default, $params);
        if ($params['State'] != 'OK') {
            throw new LarapayException($this->translateStatus($params['State']));
        }
        if ($params['token'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        $url = $this->url . 'inquiryMerchantToken/';
        $data = [
            'WSContext' => [
                'UserId' => $this->config['user_id'],
                'Password' => $this->config['password'],
            ],
            'Token' => $token,
        ];
        $result1 = $this->_request('post', $url, $data);

        $url = $this->url . 'verifyMerchantTrans/';
        $data = [
            'WSContext' => [
                'UserId' => $this->config['user_id'],
                'Password' => $this->config['password'],
            ],
            'Token' => $token,
            'RefNum' => $params['RefNum'],
        ];
        $result2 = $this->_request('post', $url, $data);

        return new VerifyResult(
            fee: 0,
            card: str_replace('********', '******', $result1['MaskPan']),
            result: $result2['Result'],
            referenceId: $result2['RefNum'],
            trackingCode: $result1['Rrn'],
        );
    }

    private function _request($method, $url, array $data = [], array $headers = [], $timeout = 10)
    {
        try {
            $result = Http::timeout($timeout)
                ->withHeaders($headers)
                ->$method($url, $data)
                ->throw()
                ->json();

            if ($result['Result'] != 'erSucceed') {
                throw new LarapayException($this->translateStatus($result['Result']));
            }

            return $result;
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
