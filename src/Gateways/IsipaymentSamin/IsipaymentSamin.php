<?php

namespace Farayaz\Larapay\Gateways\IsipaymentSamin;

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
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;

class IsipaymentSamin extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    private $url = 'https://ipg.isipayment.ir/';

    protected $statuses = [];

    protected $requirements = [
        'merchant_code',
        'merchant_password',
        'terminal_code',
        'type',
        'number_of_installment',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'api/IPGRequestPurchase';
        $params = [
            'Amount' => $amount,
            'PurchaseDate' => Carbon::now()->format('c'),
            'MerchantReferenceNumber' => $id,
            'ReturnURL' => $callbackUrl,
            'Type' => $this->config['type'],
            'NumberOfInstallment' => $this->config['number_of_installment'],
        ];

        $result = $this->_request($url, $params);
        if ($result['ResponseCode'] != 0) {
            throw new LarapayException($result['ResponseInformation']);
        }

        return new PaymentResult(
            token: $result['Token'],
            fee: 0,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to($this->url . 'IPG?Token=' . $token);

    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'ResponseCode' => null,
            'ResponseInformation' => null,
            'Token' => null,
            'RefNO' => null,
            'MerchantReferenceNumber' => null,
        ];
        $params = array_merge($default, $params);

        if ($token != $params['Token']) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        if ($params['ResponseCode'] != 0) {
            $message = $this->translateStatus($params['ResponseInformation'] ?? $params['ResponseCode']);
            throw new LarapayException($message);
        }

        $url = $this->url . 'api/ConfirmTransaction';
        $data = [
            'Token' => $token,
            'RefNO' => $params['RefNO'],
            'CONFIRM_TRANSACTION_STATUS' => 1,
        ];
        $result = $this->_request($url, $data);
        if ($result['ResponseCode'] != 0) {
            throw new LarapayException($this->translateStatus($result['ResponseInformation']));
        }

        return new VerifyResult(
            result: $result['ResponseCode'],
            card: null,
            referenceId: $result['RefNO'],
            trackingCode: $result['RefNO'],
            fee: 0,
        );
    }

    private function _request(string $url, array $data)
    {
        $data['MerchantCode'] = $this->config['merchant_code'];
        $data['MerchantPassword'] = $this->config['merchant_password'];
        $data['TerminalCode'] = $this->config['terminal_code'];

        try {
            return Http::timeout(10)
                ->post($url, $data)
                ->throw()
                ->json();
        } catch (RequestException $e) {
            $message = $e->getMessage();

            if ($e->response->status() == 400) {
                $result = $e->response->json();
                $message = Arr::join(Arr::flatten($result['ModelState']), ' ');
            }

            throw new LarapayException($message);
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
