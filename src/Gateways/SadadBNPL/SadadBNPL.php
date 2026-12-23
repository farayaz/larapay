<?php

namespace Farayaz\Larapay\Gateways\SadadBNPL;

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
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;

class SadadBNPL extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $statuses = [];

    protected $requirements = [
        'terminal_id',
        'merchant_id',
        'key',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $nationalId = $request->customer?->nationalId ?? '';
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $data = [
            'TerminalId' => $this->config['terminal_id'],
            'MerchantId' => $this->config['merchant_id'],
            'Amount' => $amount,
            'OrderId' => $id,
            'ReturnUrl' => $callbackUrl,
            'ApplicationName' => 'Bnpl',
            'UserId' => $mobile,
            'CardHolderIdentity' => $mobile,
            'PanAuthenticationType' => 2,
            'LocalDateTime' => Date::now()->format('m/d/Y g:i:s a'),
            'NationalCode' => $nationalId,
        ];
        $url = 'https://bnpl.sadadpsp.ir/Bnpl/GenerateKey';
        $result = $this->_request($url, 'post', $data);
        if ($result['ResponseCode'] != 0) {
            throw new LarapayException($result['Message']);
        }

        return new PaymentResult(
            token: $result['BnplKey'],
            fee: 0,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to('https://bnpl.sadadpsp.ir/Home?key=' . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $params = $request->params;

        $default = [
            'OrderId' => null,
            'Token' => null,
            'ResCode' => null,
        ];
        $params = array_merge($default, $params);
        if ($params['ResCode'] != 0) {
            throw new LarapayException($this->translateStatus($params['ResCode']));
        }

        $data = [
            'Token' => $params['Token'],
            'SignData' => $this->encrypt_pkcs7($params['Token']),
        ];
        $url = 'https://sadad.shaparak.ir/api/v0/BnplAdvice/Verify';
        $result = $this->_request($url, 'post', $data);
        if ($result['ResCode'] != 0) {
            throw new LarapayException($this->translateStatus($result['ResCode']));
        }

        return new VerifyResult(
            result: '0',
            card: $result['OrderId'],
            trackingCode: $result['SystemTraceNo'],
            referenceId: $result['RetrivalRefNo'],
            fee: 0,
        );
    }

    protected function _request($url, $method, array $data = [], array $headers = [])
    {
        try {
            $result = Http::timeout(10)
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

    protected function encrypt_pkcs7($str)
    {
        $key = base64_decode($this->config['key']);
        $ciphertext = openssl_encrypt($str, 'DES-EDE3', $key, OPENSSL_RAW_DATA);

        return base64_encode($ciphertext);
    }
}
