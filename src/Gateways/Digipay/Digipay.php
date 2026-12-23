<?php

namespace Farayaz\Larapay\Gateways\Digipay;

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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;

class Digipay extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://api.mydigipay.com/digipay/api/';

    protected $statuses = [
        '401-authenticate' => 'اطلاعات ورود اشتباه است',
    ];

    protected $requirements = [
        'username',
        'password',
        'client_id',
        'client_secret',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'businesses/ticket?type=0';
        $data = [
            'amount' => $amount,
            'cellNumber' => null,
            'providerId' => $id,
            'redirectUrl' => $callbackUrl,
            'userType' => 2,
        ];
        $headers = [
            'Authorization' => 'Bearer ' . $this->authenticate(),
        ];
        $result = $this->_request('post', $url, $data, $headers);

        if (($result['result']['status'] ?? -1) != 0) {
            $message = $result['result']['message'] ?? 'unknown error';
            throw new LarapayException($message);
        }

        return new PaymentResult(
            token: $result['ticket'],
            fee: 0,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to($this->url . 'purchases/ipg/pay/' . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $params = $request->params;

        $default = [
            'amount' => null,
            'providerId' => null,
            'trackingCode' => null,
            'rrn' => null,
            'pspName' => null,
            'redirectUrl' => null,
            'fundProviderCode' => null,
            'resultStatus' => null,
            'type' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['providerId'] != $id) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }

        $url = $this->url . 'purchases/verify/' . $params['trackingCode'];
        $headers = [
            'Authorization' => 'Bearer ' . $this->authenticate(),
        ];
        $result = $this->_request('post', $url, [], $headers);

        if (($result['result']['status'] ?? -1) != 0) {
            $message = $result['result']['message'] ?? 'unknown error';
            throw new LarapayException($message);
        }

        return new VerifyResult(
            result: $result['result']['status'],
            card: $result['maskedPan'],
            trackingCode: $result['trackingCode'],
            referenceId: $result['rrn'],
            fee: 0,
        );
    }

    private function authenticate()
    {
        if (Cache::get($this->tokenCacheKey())) {
            return Cache::get($this->tokenCacheKey());
        }

        $url = $this->url . 'oauth/token';
        $data = [
            'username' => $this->config['username'],
            'password' => $this->config['password'],
            'grant_type' => 'password',
        ];
        $headers = [
            'Authorization' => 'Basic ' . base64_encode($this->config['client_id'] . ':' . $this->config['client_secret']),
        ];

        $result = $this->_request('post', $url, $data, $headers);

        Cache::put($this->tokenCacheKey(), $result['access_token'], $result['expires_in'] - 10);

        return $result['access_token'];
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
            if ($e->response->status() == 401) {
                $message = '401 Unauthorized';
                if ($e->request->getUri()->getPath() == '/digipay/api/oauth/token') {
                    $message = $this->translateStatus('401-authenticate');
                }
            }
            throw new LarapayException($message);
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
