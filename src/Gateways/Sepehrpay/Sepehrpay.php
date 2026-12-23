<?php

namespace Farayaz\Larapay\Gateways\Sepehrpay;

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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;

class Sepehrpay extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    private $url = 'https://sepehr.shaparak.ir:8081/V1/PeymentApi/';

    protected $statuses = [
        '-1' => 'تراکنش پیدا نشد.',
        '-2' => 'عدم تطابق ip / تراکنش قبلا Reserve شده است.',
        '-3' => 'Exception خطای - عمومی خطای Total Error',
        '-4' => 'امکان درخواست برای این تراکنش وجود ندارد.',
        '-5' => 'آدرس IP نامعتبر می‌باشد.',
        '-6' => 'عدم فعال بودن سرویس برگشت تراکنش برای پذیرنده',
    ];

    protected $requirements = ['terminalId'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'GetToken';
        $params = [
            'Amount' => $amount,
            'callbackURL' => $callbackUrl,
            'invoiceID' => $id,
            'terminalID' => $this->config['terminalId'],
        ];

        $result = $this->_request($url, $params);
        if ($result['Status'] != 0) {
            throw new LarapayException($this->translateStatus($result['Status']));
        }

        return new PaymentResult(
            token: $result['Accesstoken'],
            fee: $this->fee($amount),
            nextAction: NextAction::SubmitForm,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = 'https://sepehr.shaparak.ir:8080/pay';
        $fields = [
            'token' => $token,
            'TerminalID' => $this->config['terminalId'],
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $amount = $request->amount;
        $params = $request->params;

        $default = [
            'respcode' => null,
            'cardnumber' => null,
            'rrn' => null,
            'tracenumber' => null,
            'amount' => null,
            'invoiceid' => null,
            'terminalid' => null,
            'digitalreceipt' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['invoiceid'] != $id) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }
        if ($params['respcode'] != 0) {
            throw new LarapayException($this->translateStatus($params['respcode']));
        }

        if (
            $amount != $params['amount'] || $id != $params['invoiceid'] || $this->config['terminalId'] != $params['terminalid']
        ) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        $url = $this->url . 'Advice';
        $data = [
            'Tid' => $this->config['terminalId'],
            'digitalreceipt' => $params['digitalreceipt'],
        ];
        $result = $this->_request($url, $data);

        if ($result['Status'] == 'Ok' && $result['ReturnId'] == $amount) {
            return new VerifyResult(
                result: $params['respcode'] . ' - ' . $result['Status'],
                card: $params['cardnumber'],
                referenceId: $params['rrn'],
                trackingCode: $params['tracenumber'],
                fee: $this->fee($amount),
            );
        }
        throw new LarapayException($this->translateStatus($result['Status']));
    }

    private function _request(string $url, array $data)
    {
        try {
            return Http::timeout(10)
                ->post($url, $data)
                ->throw()
                ->json();
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
