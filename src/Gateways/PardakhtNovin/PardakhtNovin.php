<?php

namespace Farayaz\Larapay\Gateways\PardakhtNovin;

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

class PardakhtNovin extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://pna.shaparak.ir/';

    protected $statuses = [
        'Canceled By User' => 'لغو شده توسط مشتری',
        'erAAS_InvalidUseridOrPass' => 'کد کاربری یا رمز عبور صحیح نیست',
        'erMts_InvalidUseridOrPass' => 'رمز یا کد کاربری معتبر نمی‌باشد',
    ];

    protected $requirements = [
        'userId',
        'password',
        'terminalId',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'ref-payment2/RestServices/mts/generateTokenWithNoSign/';
        $params = [
            'WSContext' => [
                'UserId' => $this->config['userId'],
                'Password' => $this->config['password'],
            ],
            'TransType' => 'EN_GOODS',
            'ReserveNum' => $id,
            'Amount' => $amount,
            'TerminalId' => $this->config['terminalId'],
            'RedirectUrl' => $callbackUrl,
        ];
        $result = $this->_request('post', $url, $params);

        if ($result['Result'] != 'erSucceed') {
            throw new LarapayException($this->translateStatus($result['Result']));
        }

        return new PaymentResult(
            token: $result['Token'],
            fee: $this->fee($amount),
            nextAction: NextAction::SubmitForm,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = $this->url . '_ipgw_/payment/';
        $fields = [
            'token' => $token,
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $amount = $request->amount;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'State' => null,
            'token' => null,
            'CardMaskPan' => null,
            'CustomerRefNum' => null,
            'RefNum' => null,
            'TraceNo' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['State'] != 'OK') {
            throw new LarapayException($this->translateStatus($params['State']));
        }

        if ($params['token'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        $url = $this->url . 'ref-payment2/RestServices/mts/verifyMerchantTrans/';
        $data = [
            'WSContext' => [
                'UserId' => $this->config['userId'],
                'Password' => $this->config['password'],
            ],
            'Token' => $params['token'],
            'RefNum' => $params['RefNum'],
        ];
        $result = $this->_request('post', $url, $data);

        if ($result['Result'] != 'erSucceed') {
            throw new LarapayException($this->translateStatus($result['Result']));
        }

        return new VerifyResult(
            result: $params['State'],
            card: $params['CardMaskPan'],
            trackingCode: $params['CustomerRefNum'],
            referenceId: $params['TraceNo'],
            fee: $this->fee($amount),
        );
    }

    private function _request(string $method, string $url, array $data = [], array $headers = [], $timeout = 10)
    {
        try {
            $result = Http::timeout($timeout)
                ->withHeaders($headers)
                ->$method($url, $data)
                ->throw()
                ->json();

            return $result;
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
