<?php

namespace Farayaz\Larapay\Gateways\AsanPardakht;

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
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;

class AsanPardakht extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $statuses = [
        'http-401' => 'Unauthorized',
    ];

    protected $requirements = [
        'username',
        'password',
        'merchant_configuration_id',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $params = [
            'serviceTypeId' => 1,
            'localInvoiceId' => $id,
            'amountInRials' => $amount,
            'localDate' => Date::now()->format('Ymd His'),
            'callbackURL' => $callbackUrl,
            'additionalData' => '',
            'paymentId' => 0,
        ];
        $result = $this->_request('post', 'Token', $params);

        return new PaymentResult(
            token: $result,
            fee: 0,
            nextAction: NextAction::SubmitForm,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = 'https://asan.shaparak.ir';
        $fields = [
            'RefId' => $token,
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $params = $request->params;

        $default = [
            'PaygateTranId' => null,
            'MerchantShaparakFee' => null,
            'ReturningParams' => null,
        ];
        $params = array_merge($default, $params);

        if (count(array_filter($params)) != 3) {
            throw new LarapayException($this->translateStatus('failed'));
        }

        $data = [
            'localInvoiceId' => $id,
        ];
        $result = $this->_request('get', 'TranResult', $data);
        if ($result['payGateTranID'] != $params['PaygateTranId']) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }
        // if ($result['serviceStatusCode'] != 0) {
        //     throw new LarapayException($this->translateStatus('failed'));
        // }

        $data = [
            'payGateTranId' => $result['payGateTranId'],
        ];
        $this->_request('post', 'Verify', $data);
        $this->_request('post', 'Settlement', $data);

        return new VerifyResult(
            fee: 0,
            card: $result['cardNumber'],
            result: 'OK',
            referenceId: $result['rrn'],
            trackingCode: $result['payGateTranId'],
        );
    }

    private function _request($method, $url, array $data = [], array $headers = [], $timeout = 10)
    {
        $url = 'https://ipgrest.asanpardakht.ir/v1/' . $url;
        $data['merchantConfigurationId'] = $this->config['merchant_configuration_id'];
        $headers = [
            'usr' => $this->config['username'],
            'pwd' => $this->config['password'],
        ];

        try {
            $response = Http::timeout($timeout)
                ->withHeaders($headers)
                ->$method($url, $data)
                ->throw();

            if (str_contains($response->header('Content-Type'), 'application/json')) {
                $result = $response->json();
            } else {
                $result = $response->body();
            }

            return $result;
        } catch (RequestException $e) {
            $message = $e->getMessage();
            if ($e->response) {
                if ($e->response->status() == 401) {
                    $message = $this->translateStatus('http-401');
                }
                if ($e->response->status() == 571) {
                    $result = $e->response->json();
                    $message = $this->translateStatus($result['error']['message']);
                }
            }
            throw new LarapayException($message);
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
