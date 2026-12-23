<?php

namespace Farayaz\Larapay\Gateways\Shepa;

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

class Shepa extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $statuses = [];

    protected $requirements = ['api'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $url = $this->_url('api/v1/token');
        $params = [
            'api' => $this->config['api'],
            'amount' => $amount,
            'callback' => $callbackUrl,
            'mobile' => $mobile,
            'email' => '',
            'cardnumber' => '',
            'description' => $id,
        ];
        $result = $this->_request('post', $url, $params);

        return new PaymentResult(
            token: $result['result']['token'],
            fee: 0,
        );
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $amount = $request->amount;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'status' => null,
            'token' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['token'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        if ($params['status'] != 'success') {
            throw new LarapayException($this->translateStatus($params['status']));
        }

        $url = $this->_url('api/v1/verify');
        $data = [
            'token' => $token,
            'amount' => $amount,
            'api' => $this->config['api'],
        ];
        $result = $this->_request('post', $url, $data);
        if ($amount != $result['result']['amount']) {
            throw new LarapayException($this->translateStatus('amount-mismatch'));
        }

        return new VerifyResult(
            fee: 0,
            card: $result['result']['card_pan'],
            result: 'OK',
            referenceId: $result['result']['refid'],
            trackingCode: $result['result']['transaction_id'],
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to($this->_url('v1/' . $token));
    }

    private function _request($method, $url, array $data = [], array $headers = [], $timeout = 10)
    {
        try {
            $result = Http::timeout($timeout)
                ->withHeaders($headers)
                ->$method($url, $data)
                ->throw()
                ->json();

            if (! $result['success']) {
                $message = $this->translateStatus(implode(', ', $result['error']));
                throw new LarapayException($message);
            }
            if (! empty($result['errors'])) {
                $message = $this->translateStatus($result['message'] ?: implode(', ', $result['errors']));
                throw new LarapayException($message);
            }

            return $result;
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }

    protected function _url($path)
    {
        $url = 'https://merchant.shepa.com/';
        if ($this->config['api'] == 'sandbox') {
            $url = 'https://sandbox.shepa.com/';
        }

        return $url . $path;
    }
}
