<?php

namespace Farayaz\Larapay\Gateways\IdPay;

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
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;

class IdPay extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://api.idpay.ir';

    protected $statuses = [
        '1' => 'پرداخت انجام نشده است.',
        '2' => 'پرداخت ناموفق بوده است.',
        '3' => 'خطا رخ داده است.',
        '4' => 'بلوکه شده.',
        '5' => 'برگشت به پرداخت کننده.',
        '6' => 'برگشت خورده سیستمی.',
        '7' => 'انصراف از پرداخت',
        '8' => 'به درگاه پرداخت منتقل شد',
        '10' => 'در انتظار تایید پرداخت.',
        '100' => 'پرداخت تایید شده است.',
        '101' => 'پرداخت قبلا تایید شده است.',
        '200' => 'به دریافت کننده واریز شد.',
    ];

    protected $requirements = ['apiKey', 'sandbox'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . '/v1.1/payment';

        $params = [
            'order_id' => $id,
            'amount' => $amount,
            'callback' => $callbackUrl,
            'name' => null,
            'phone' => null,
            'mail' => null,
            'desc' => null,
            'reseller' => null,
        ];

        $result = $this->_request('post', $url, $params);

        return new PaymentResult(
            token: $result['id'],
            fee: $this->fee($amount),
        );
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $amount = $request->amount;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'id' => null,
            'date' => null,
            'amount' => null,
            'status' => null,
            'card_no' => null,
            'track_id' => null,
            'order_id' => null,
            'hashed_card_no' => null,
        ];
        $params = array_merge($default, $params);
        if ($params['status'] != '10') {
            throw new LarapayException($this->translateStatus($params['status']));
        }
        if ($params['id'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        $url = $this->url . '/v1.1/payment/verify';
        $data = [
            'id' => $token,
            'order_id' => $id,
        ];
        $result = $this->_request('post', $url, $data);
        if ($result['status'] != '100') {
            throw new LarapayException($this->translateStatus($result['status']));
        }

        return new VerifyResult(
            fee: $this->fee($amount),
            card: $result['payment']['card_no'],
            result: $result['status'],
            referenceId: $result['track_id'],
            trackingCode: $result['payment']['track_id'],
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $url = 'https://idpay.ir/p/ws' . ($this->config['sandbox'] ? '-sandbox' : '') . '/' . $token;

        return Redirect::to($url);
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
            $message = $e->getMessage();
            if ($e->response->status() == 400) {
                $result = $e->response->json();
                $message = $this->translateStatus($result['error_message'] ?? 'unknown error');
            }
            throw new LarapayException($message);
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
