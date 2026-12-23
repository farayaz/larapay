<?php

namespace Farayaz\Larapay\Gateways\Zibal;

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

class Zibal extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://gateway.zibal.ir/';

    protected $statuses = [
        '-1' => 'در انتظار پردخت',
        '-2' => 'خطای داخلی',
        '1' => 'پرداخت شده - تاییدشده',
        '2' => 'پرداخت شده - تاییدنشده',
        '3' => 'لغوشده توسط کاربر',
        '4' => '‌شماره کارت نامعتبر می‌باشد.',
        '5' => '‌موجودی حساب کافی نمی‌باشد.',
        '6' => 'رمز واردشده اشتباه می‌باشد.',
        '7' => '‌تعداد درخواست‌ها بیش از حد مجاز می‌باشد.',
        '8' => '‌تعداد پرداخت اینترنتی روزانه بیش از حد مجاز می‌باشد.',
        '9' => 'مبلغ پرداخت اینترنتی روزانه بیش از حد مجاز می‌باشد.',
        '10' => '‌صادرکننده‌ی کارت نامعتبر می‌باشد.',
        '11' => '‌خطای سوییچ',
        '12' => 'کارت قابل دسترسی نمی‌باشد.',
        '100' => 'با موفقیت تایید شد.',
        '102' => 'merchant یافت نشد.',
        '103' => 'merchant غیرفعال',
        '104' => 'merchant نامعتبر',
        '105' => 'amount بایستی بزرگتر از 1,000 ریال باشد.',
        '106' => 'callbackUrl نامعتبر می‌باشد. (شروع با http و یا https)',
        '113' => 'amount مبلغ تراکنش از سقف میزان تراکنش بیشتر است.',
        '201' => 'قبلا تایید شده',
        '202' => 'سفارش پرداخت نشده یا ناموفق بوده است.',
        '203' => 'trackId نامعتبر می‌باشد.',
    ];

    protected $requirements = ['merchant'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'v1/request';
        $params = [
            'merchant' => $this->config['merchant'],
            'amount' => $amount,
            'callbackUrl' => $callbackUrl,
            'description' => null,
            'orderId' => $id,
            'mobile' => null,
            'allowedCards' => null,
            'ledgerId' => null,
            'linkToPay' => null,
            'sms' => null,
        ];

        $result = $this->_request('post', $url, $params);

        return new PaymentResult(
            token: $result['trackId'],
            fee: $this->fee($amount),
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to($this->url . 'start/' . $token);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $amount = $request->amount;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'success' => null,
            'trackId' => null,
            'orderId' => null,
            'status' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['trackId'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }
        if ($params['success'] != 1) {
            throw new LarapayException($this->translateStatus($params['status']));
        }

        $url = $this->url . 'v1/verify';
        $data = [
            'merchant' => $this->config['merchant'],
            'trackId' => $token,
        ];
        $result = $this->_request('post', $url, $data);

        return new VerifyResult(
            result: $this->translateStatus($result['status']),
            card: $result['cardNumber'],
            trackingCode: $result['refNumber'],
            referenceId: $result['refNumber'],
            fee: $this->fee($amount),
        );
    }

    private function _request($method, $url, array $data = [], array $headers = [], $timeout = 10)
    {
        try {
            $result = Http::timeout($timeout)
                ->withHeaders($headers)
                ->$method($url, $data)
                ->throw()
                ->json();

            if ($result['result'] != 100) {
                throw new LarapayException($this->translateStatus($result['result']));
            }

            return $result;
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
