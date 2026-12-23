<?php

namespace Farayaz\Larapay\Gateways\PEP;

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
use Morilog\Jalali\Jalalian;

class PEP extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://pep.shaparak.ir/dorsa1';

    protected $statuses = [];

    protected $requirements = [
        'username',
        'password',
        'terminal_number',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $nationalId = $request->customer?->nationalId ?? '';
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $data = [
            'amount' => $amount,
            'invoice' => $id,
            'invoiceDate' => Jalalian::now()->format('Y-m-d'),
            'serviceCode' => 8,
            'serviceType' => 'PURCHASE',
            'callbackApi' => $callbackUrl,
            'payerMail' => '',
            'payerName' => '',
            'mobileNumber' => $mobile,
            'terminalNumber' => $this->config['terminal_number'],
            'description' => $id,
            'pans' => '',
            'nationalCode' => $nationalId,
        ];
        $result = $this->_request('post', 'api/payment/purchase', $data);

        return new PaymentResult(
            token: $result['data']['urlId'],
            fee: 0,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to($this->url . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'invoiceId' => null,
            'status' => null,
            'referenceNumber' => null,
            'trackId' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['status'] != 'success') {
            throw new LarapayException($this->translateStatus('failed'));
        }
        if ($params['invoiceId'] != $id) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }

        $data = [
            'invoice' => $id,
            'urlId' => $token,
        ];
        $result = $this->_request('post', 'api/payment/confirm-transactions', $data);

        return new VerifyResult(
            result: 'OK',
            card: $result['data']['maskedCardNumber'],
            trackingCode: $result['data']['trackId'],
            referenceId: $result['data']['referenceNumber'],
            fee: 0,
        );
    }

    private function authenticate()
    {
        if (Cache::get($this->tokenCacheKey())) {
            return Cache::get($this->tokenCacheKey());
        }

        $data = [
            'username' => $this->config['username'],
            'password' => $this->config['password'],
        ];
        $result = $this->_request('post', 'token/getToken', $data);

        Cache::put($this->tokenCacheKey(), $result['token'], 300);

        return $result['token'];
    }

    private function _request($method, $url, array $data = [], array $headers = [])
    {
        if ($url != 'token/getToken') {
            $headers['Authorization'] = 'Bearer ' . $this->authenticate();
        }

        try {
            $result = Http::timeout(10)
                ->withHeaders($headers)
                ->$method($this->url . $url, $data)
                ->throw()
                ->json();

            if ($result['resultCode'] != '0') {
                throw new LarapayException($this->translateStatus($result['resultMsg']));
            }

            return $result;
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
