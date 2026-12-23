<?php

namespace Farayaz\Larapay\Gateways\Keepa;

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

class Keepa extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://api.kipaa.ir/ipg/v1/supplier/';

    protected $statuses = [
        'verify-status-false' => 'تایید اولیه نا موفق',
        'confirm-status-false' => 'تایید ثانویه نا موفق',

        100 => 'تراکنش با موفقیت ایجاد شد.',
        101 => 'خطا در ثبت تراکنش',
        102 => 'انصراف کاربر در مراحل میانی پرداخت',
        103 => 'بازگشت به سایت پذیرنده',

        200 => 'عملیات با موفقیت انجام شد.',
        404 => 'آدرس URL درخواستی شما وجود ندارد.',
        405 => 'توکن نامعتبر است.',
        406 => 'مقادیر ورودی قابل پردازش نیست.',
        416 => 'مبلغ وارد شده نامعتبر است.',
        500 => 'خطایی در سرور رخ داده است. لطفا بعدا تلاش کنید.',
        503 => 'سرویس به صورت موقت در دسترس نمی‌باشد.',
    ];

    protected $requirements = ['token'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $mobile = $request->customer?->mobile ?? '';
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'request_payment_token';
        $params = [
            'Amount' => $amount,
            'CallBack_Url' => $callbackUrl,
            'mobile' => $mobile,
            'Details' => $id,
        ];
        $result = $this->_request('post', $url, $params);

        return new PaymentResult(
            token: $result['Content']['payment_token'],
            fee: 0,
            nextAction: NextAction::SubmitForm,
        );
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $amount = $request->amount;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'payment_token' => null,
            'reciept_number' => null,
            'state' => null,
            'msg' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['payment_token'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }

        if ($params['state'] != 100) {
            throw new LarapayException($params['state'] ?? $params['msg']);
        }

        $data = [
            'payment_token' => $token,
            'reciept_number' => $params['reciept_number'],
        ];

        $url = $this->url . 'verify_transaction';
        $result = $this->_request('post', $url, $data);
        if ($result['Content']['Status'] != true) {
            throw new LarapayException($this->translateStatus('verify-status-false'));
        }
        if ($amount != $result['Content']['Amount']) {
            throw new LarapayException($this->translateStatus('amount-mismatch'));
        }

        $url = $this->url . 'confirm_transaction';
        $result = $this->_request('post', $url, $data);
        if ($result['Content']['Status'] != true) {
            throw new LarapayException($this->translateStatus('confirm-status-false'));
        }

        return new VerifyResult(
            fee: 0,
            card: null,
            result: 'OK',
            referenceId: $result['Content']['ConfirmTransactionNumber'],
            trackingCode: $params['reciept_number'],
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = 'https://ipg.kipaa.ir';
        $fields = [
            'payment_token' => $token,
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }

    private function _request($method, $url, array $data = [], array $headers = [], $timeout = 10)
    {
        $headers['Authorization'] = 'Bearer ' . $this->config['token'];
        try {
            $result = Http::timeout($timeout)
                ->withHeaders($headers)
                ->$method($url, $data)
                ->throw()
                ->json();

            if (! $result['Success']) {
                $message = $this->translateStatus($result['Message'] ?? $result['Status']);
                throw new LarapayException($message);
            }

            return $result;
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }
}
