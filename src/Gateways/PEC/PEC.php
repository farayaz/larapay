<?php

namespace Farayaz\Larapay\Gateways\PEC;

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
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use SoapClient;
use SoapFault;

class PEC extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $statuses = [
        '-126' => 'کد شناسایی پذیرنده معتبر نمی‌باشد',
    ];

    protected $requirements = ['login_account'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        ini_set('default_socket_timeout', 10);
        $data = [
            'requestData' => [
                'LoginAccount' => $this->config['login_account'],
                'Amount' => $amount,
                'OrderId' => $id,
                'CallBackUrl' => $callbackUrl,
                'AdditionalData' => $id,
                'Originator' => $mobile,
            ],
        ];
        try {
            $client = new SoapClient('https://pec.shaparak.ir/NewIPGServices/Sale/SaleService.asmx?WSDL');
            $response = $client->SalePaymentRequest($data);
        } catch (SoapFault $e) {
            throw new LarapayException($e->getMessage());
        }
        $result = $response->SalePaymentRequestResult;
        if ($result->Status != 0 || $result->Token <= 0) {
            throw new LarapayException($result->Message);
        }

        return new PaymentResult(
            token: $result->Token,
            fee: $this->fee($amount),
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to('https://pec.shaparak.ir/NewIPG/?Token=' . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $amount = $request->amount;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'Token' => null,
            'Status' => null,
            'OrderId' => null,
            'TerminalNo' => null,
            'RRN' => null,
            'HashCardNumber' => null,
            'Amount' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['Token'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }
        if ($params['Amount'] != $amount) {
            throw new LarapayException($this->translateStatus('amount-mismatch'));
        }
        if ($params['Status'] != 0) {
            throw new LarapayException($this->translateStatus($params['Status'] ?: 'failed'));
        }

        ini_set('default_socket_timeout', 10);
        $data = [
            'requestData' => [
                'LoginAccount' => $this->config['login_account'],
                'Token' => $token,
            ],
        ];
        try {
            $client = new SoapClient('https://pec.shaparak.ir/NewIPGServices/Confirm/ConfirmService.asmx?WSDL');
            $response = $client->ConfirmPayment($data);
        } catch (SoapFault $e) {
            throw new LarapayException($e->getMessage());
        }
        $result = $response->ConfirmPaymentResult;

        if ($result->Status != 0 || $result->RRN <= 0) {
            throw new LarapayException($this->translateStatus($result->Status));
        }

        return new VerifyResult(
            card: $result->CardNumberMasked,
            trackingCode: $result->RRN,
            referenceId: $result->RRN,
            result: $result->Status,
            fee: 0,
        );
    }
}
