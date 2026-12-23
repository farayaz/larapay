<?php

namespace Farayaz\Larapay\Gateways\SalamPay;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Gateways\GatewayAbstract;
use Farayaz\Larapay\Interfaces\AcceptsOrders;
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

class SalamPay extends GatewayAbstract implements AcceptsOrders, CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://salam-pay-api.basalam.com/public-api/v1/';

    protected $requirements = ['client_secret'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $params = [
            'reference_id' => $id,
            'amount' => $amount,
            'callback_url' => $callbackUrl,
            'mobile' => $mobile,
            'items' => $request->order ? OrderMapper::map($request->order) : [[
                'id' => 1,
                'title' => 'transaction',
                'unit_price' => $amount,
                'quantity' => 1,
                'category' => [
                    'id' => 1,
                    'title' => 'transaction',
                ],
            ]],
        ];
        foreach (['seller_user_id', 'configs'] as $key) {
            if (isset($this->config[$key])) {
                $params[$key] = $this->config[$key];
            }
        }

        $result = $this->_request('post', 'sessions', $params);
        if (! is_string($result['url'] ?? null) || ! str_starts_with($result['url'], 'https://')
            || ! filter_var($result['url'], FILTER_VALIDATE_URL)) {
            throw new LarapayException($this->translateStatus('failed'));
        }

        return new PaymentResult(
            token: $result['url'],
            fee: 0,
            paymentUrl: $result['url'],
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::away($token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $amount = $request->amount;
        $params = $request->params;

        if (! in_array($params['reference_id'] ?? null, [$id, (string) $id], true)) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }

        $result = $this->_request('get', 'payments/references/' . $id);

        if (($result['reference_id'] ?? null) !== $id) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }
        if (($result['amount'] ?? null) !== $amount) {
            throw new LarapayException($this->translateStatus('amount-mismatch'));
        }
        if (($result['status']['name'] ?? null) !== 'SUCCEEDED') {
            throw new LarapayException($this->translateStatus('failed'));
        }
        if (! is_int($result['id'] ?? null) || ! is_string($result['key'] ?? null) || $result['key'] === '') {
            throw new LarapayException($this->translateStatus('failed'));
        }

        return new VerifyResult(
            fee: 0,
            card: null,
            result: 'OK',
            referenceId: (string) $result['id'],
            trackingCode: $result['key'],
        );
    }

    private function _request(string $method, string $path, array $data = []): array
    {
        try {
            $result = Http::timeout(10)
                ->acceptJson()
                ->withHeaders(['X-Client-Secret' => $this->config['client_secret']])
                ->withoutRedirecting()
                ->$method($this->url . $path, $data);
            $result->throw();

            $body = $result->json();
            if (! $result->successful() || ! is_array($body)) {
                throw new LarapayException($this->translateStatus('failed'));
            }

            return $body;
        } catch (RequestException $e) {
            $message = $e->response->json('errors.0.message') ?? $e->response->json('message');

            throw new LarapayException(
                is_string($message) && $message !== '' ? $message : $e->getMessage(),
                $e->response->status()
            );
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
