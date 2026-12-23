<?php

namespace Farayaz\Larapay\Gateways\Vandar;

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

class Vandar extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://ipg.vandar.io/';

    protected $statuses = [];

    protected $requirements = [
        'api_key',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $data = [
            'api_key' => $this->config['api_key'],
            'amount' => $amount,
            'callback_url' => $callbackUrl,
            'mobile_number' => $mobile,
            'factorNumber' => $id,
            'description' => 'transaction:' . $id,
            'comment' => $id,
            'valid_card_number' => [],
        ];
        $result = $this->_request('post', 'api/v4/send', $data);

        return new PaymentResult(
            token: $result['token'],
            fee: 0,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to($this->url . 'v4/' . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'token' => null,
            'payment_status' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['payment_status'] != 'OK') {
            throw new LarapayException($this->translateStatus('failed'));
        }
        if ($params['token'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        $data = [
            'api_key' => $this->config['api_key'],
            'token' => $token,
        ];
        $result = $this->_request('post', 'api/v4/verify', $data);

        return new VerifyResult(
            result: 'OK',
            card: $result['cardNumber'],
            trackingCode: $result['transId'],
            referenceId: $result['transId'],
            fee: $result['wage'] + $result['shaparakWage'],
        );
    }

    private function _request($method, $url, array $data = [], array $headers = [])
    {
        try {
            $result = Http::timeout(10)
                ->withHeaders($headers)
                ->$method($this->url . $url, $data)
                ->throw()
                ->json();

            if ($result['status'] != '1') {
                throw new LarapayException(implode(', ', $result['errors']));
            }

            return $result;
        } catch (RequestException $e) {
            $message = $e->getMessage();
            if ($e->response->status() == 422) {
                $result = $e->response->json();
                $message = implode(', ', $result['errors']);
            }
            throw new LarapayException($message);
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
