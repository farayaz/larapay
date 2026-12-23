<?php

namespace Farayaz\Larapay\Gateways\TejaratBajet;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Enums\NextAction;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Gateways\GatewayAbstract;
use Farayaz\Larapay\Interfaces\BulkCheckableInterface;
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
use Illuminate\Support\Facades\View;

class TejaratBajet extends GatewayAbstract implements BulkCheckableInterface, CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $statuses = [
        'TrackerAlreadyUsed' => 'کد پیگیری تکراری',
    ];

    protected $requirements = [
        'client_id',
        'client_secret',
        'username',
        'password',
        'sandbox',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $nationalId = $request->customer?->nationalId ?? '';

        $url = 'customers/' . $nationalId . '/balance';
        $result = $this->_request('get', $url);
        if ($result['result']['balance'] < $amount) {
            throw new LarapayException('باجت: عدم موجودی کافی. موجودی: ' . number_format($result['result']['balance']) . ' ریال');
        }

        $url = 'customers/' . $nationalId . '/purchases/authorization?trackId=' . $id;
        $data = [
            'amount' => $amount,
            'description' => $id,
        ];
        $this->_request('post', $url, $data);

        return new PaymentResult(
            token: $id,
            fee: 0,
            nextAction: NextAction::EnterOtp,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return View::make('larapay::otp', compact('callbackUrl'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $amount = $request->amount;
        $nationalId = $request->customer?->nationalId ?? '';
        $params = $request->params;

        $default = [
            'otp' => null,
        ];
        $params = array_merge($default, $params);

        // purchases
        $url = 'customers/' . $nationalId . '/purchases?trackId=' . $id;
        $data = [
            'otp' => $params['otp'],
            'amount' => $amount,
            'description' => $id,
        ];
        $this->_request('post', $url, $data);

        // advice
        $url = 'customers/' . $nationalId . '/purchases/advice?trackId=' . $id;
        $result = $this->_request('post', $url);

        return new VerifyResult(
            result: $result['message'],
            card: null,
            trackingCode: $result['result']['referenceNumber'],
            referenceId: $result['result']['referenceNumber'],
            fee: 0,
        );
    }

    public function bulkCheck(callable $successCallback, callable $unsuccessCallback): void
    {
        $list = [];
        for ($i = 1; $i <= 2; $i++) {
            $result = $this->_request('get', 'customers/purchases', ['PageNumber' => $i, 'pageSize' => 50]);
            $list = array_merge($list, $result['result']);
        }

        foreach ($list as $item) {
            $id = $item['trackId'];
            if ($item['status'] == 'ADVICED') {
                $successCallback(
                    new TransactionIdentity(id: $id),
                    [
                        'result' => $item['status'],
                        'card' => null,
                        'tracking_code' => $item['referenceNumber'] ?? null,
                        'reference_id' => $item['referenceNumber'] ?? null,
                        'amount' => $item['amount'],
                        'fee' => 0,
                    ]
                );
            } elseif ($item['status'] == 'REVERSED') {
                $unsuccessCallback(new TransactionIdentity(id: $id));
            }
        }
    }

    public function authenticate()
    {
        if (Cache::get(__METHOD__)) {
            return Cache::get(__METHOD__);
        }
        $data = [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'grant_type' => 'password',
            'username' => $this->config['username'],
            'password' => $this->config['password'],
        ];
        $result = $this->_request('post', 'token', $data);
        Cache::put(__METHOD__, $result['access_token'], $result['expires_in'] - 10);

        return $result['access_token'];
    }

    private function _request($method, $url, array $data = [], array $headers = [], $timeout = 10)
    {
        $as = 'asForm';
        $fullUrl = 'https://smq.stts.ir/';
        if ($url != 'token') {
            $fullUrl .= 'facilitycustomer/api/v1/';
            $as = 'asJson';
            $headers['Authorization'] = 'Bearer ' . $this->authenticate();
        }
        $fullUrl .= $url;

        try {
            return Http::timeout($timeout)
                ->$as()
                ->withHeaders($headers)
                ->$method($fullUrl, $data)
                ->throw()
                ->json();
        } catch (RequestException $e) {
            $message = $e->getMessage();
            $result = $e->response->json();
            if (isset($result['error'])) {
                $message = $this->translateStatus($result['error']);
            }
            if (isset($result['error_description'])) {
                $message = $this->translateStatus($result['error_description']);
            }
            if (isset($result['title'])) {
                $message = $this->translateStatus($result['title']);
            }
            if (isset($result['detail'])) {
                $message = $result['detail'];
            }
            throw new LarapayException('باجت: ' . $message);
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
