<?php

namespace Farayaz\Larapay\Gateways\Sepal;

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

class Sepal extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://sepal.ir/';

    protected $statuses = [
    ];

    protected $requirements = ['api_key'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $params = [
            'apiKey' => $this->config['api_key'],
            'amount' => $amount,
            'callbackUrl' => $callbackUrl,
            'invoiceNumber' => $id,
            // 'payerName' => '',
            'payerMobile' => $mobile,
            // 'payerEmail' => '',
            'description' => $id,
        ];
        $result = $this->_request('post', $this->url . 'api/request.json', $params);

        return new PaymentResult(
            token: $result['paymentNumber'],
            fee: 0,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to($this->url . 'payment/' . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'status' => null,
            'paymentNumber' => null,
            'invoiceNumber' => null,
        ];
        $params = array_merge($default, $params);
        if ($params['status'] != 1) {
            throw new LarapayException($this->translateStatus('failed'));
        }
        if ($params['paymentNumber'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }
        if ($params['invoiceNumber'] != $id) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }

        $data = [
            'apiKey' => $this->config['api_key'],
            'paymentNumber' => $token,
            'invoiceNumber' => $id,
        ];
        $result = $this->_request('post', $this->url . 'api/verify.json', $data);

        return new VerifyResult(
            fee: 0,
            card: $result['cardNumber'] ?? null,
            result: 'OK',
            referenceId: $token,
            trackingCode: $token,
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

            if ($result['status'] != 1) {
                throw new LarapayException($this->translateStatus($result['message'] ?? 'unknown error'));
            }

            return $result;
        } catch (RequestException $e) {
            $message = $e->getMessage();
            throw new LarapayException($message);
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
