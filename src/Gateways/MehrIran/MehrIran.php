<?php

namespace Farayaz\Larapay\Gateways\MehrIran;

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
use Morilog\Jalali\Jalalian;

class MehrIran extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://kalayeiranipg.qmb.ir/pg/';

    protected $statuses = [
        '03' => 'طرح اقساطی پذیرنده با کارت منطبق نیست.',
        '06' => 'بروز خطای سیستمی',
        '12' => 'تراکنش نامعتبر است.',
        '25' => 'عدم وجود اطلاعات مورد نظر جهت به روز آوری یا انجام عملیات.',
        '31' => 'جدول آزادسازی پذیرنده تعریف نشده است.',
        '33' => 'تاریخ انقضا کارت سپری شده',
        '39' => 'کارت حساب اعتباری ندارد.',
        '41' => 'کارت مفقودی می باشد.',
        '51' => 'موجودی کافی نمی باشد.',
        '54' => 'تاریخ انقضا کارت سپری شده است.',
        '55' => 'رمز کارت وارد شده اشتباه می باشد.',
        '60' => 'پذیرنده غیرفعال می باشد.',
        '75' => 'تعداد دفعات ورود رمز بیش از حد مجاز است.',
        '84' => 'وضعیت سامانه یا بانک غیرفعال می باشد.',
        '96' => 'بروز خطای سیستمی در انجام تراکنش.',

        '9102' => 'مبلغ تراکنش بیشتر یا کمتر از حد مجاز می باشد.',
        '9105' => 'تقسیم وجه برای پذیرنده غیرفعال است.',
        '9201' => 'مشتری از پرداخت انصراف داده است.',
        '9214' => 'شماره تراکنش معتبر نمی باشد.',
        '9215' => 'چرخه تراکنش نقض شده است.',
        '9217' => 'تراکنش دارای مغایرت می باشد.',
        '9219' => 'زمان انجام تراکنش به پایان رسیده و لغو شده است.',
        '9220' => 'تراکنش قبلا لغو شده است.',
        '9221' => 'تراکنش قبلا با موفقیت انجام شده',
        '9222' => 'دسترسی هم زمان به تراکنش',
        '9223' => 'خطای غیر منتظره',
        '9224' => 'قبض قبلا پرداخت شده است',
        '9301' => 'درخواست با امضای دیجیتال مطابقت ندارد',
        '9302' => 'دسترسی غیر مجاز',
        '9501' => 'از شبکه پرداخت پاسخی دریافت نشد',
        '9601' => 'پارامترهای ورودی اشتباه می باشد',
        '9701' => 'ترمینال در سیستم وجود ندارد',
        '9702' => 'کد ملی پذیرنده در سیستم وجود ندارد',
        '9703' => 'کد ملی مشتری در سیستم وجود ندارد',
        '9704' => 'شماره موبایل مشتری در سیستم وجود ندارد',
        '9705' => 'ارسال رمز با خطا مواجه شد',
        '9706' => 'شماره کارت مشتری در سیستم وجود ندارد.',
    ];

    protected $requirements = [
        'terminal_id',
        'merchant_nid',
        'encrypt_key',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $url = $this->url . 'service/vpos/trxReq';
        $params = [
            'terminal-id' => $this->config['terminal_id'],
            'merchant-nid' => $this->config['merchant_nid'],
            'order-id' => $id,
            'revert-url' => $callbackUrl,
            'trxtype' => 'sale',
            'amount' => $amount,
            'date' => Jalalian::now()->format('Y/m/d H:i'),
        ];
        $params['sign'] = $this->sign($params);

        $result = $this->_request('post', $url, $params);

        return new PaymentResult(
            token: $result['transaction-id'],
            fee: 0,
            nextAction: NextAction::SubmitForm,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = $this->url . 'pay';
        $fields = [
            'transaction_id' => $token,
            'sign' => $this->sign([$token]),
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'resp-code' => 'null',
            'transaction-id' => null,
            'trace' => null,
            'rrn' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['resp-code'] != '00') {
            throw new LarapayException($this->translateStatus($params['resp-code']));
        }
        if ($params['transaction-id'] != $token) {
            throw new LarapayException($this->translateStatus('id-missmatch'));
        }

        $url = $this->url . 'service/vpos/trxConfirm';
        $data = [
            'transaction-id' => $token,
            'operation' => 'confirm',
        ];
        $data['sign'] = $this->sign($data);

        $result = $this->_request('post', $url, $data);
        if ($result['transaction-id'] != $token) {
            throw new LarapayException($this->translateStatus('token-missmatch'));
        }

        return new VerifyResult(
            result: $params['resp-code'],
            card: null,
            trackingCode: $params['trace'],
            referenceId: $params['rrn'],
            fee: 0,
        );
    }

    protected function _request($method, $url, array $data = [], array $headers = [], $timeout = 10)
    {
        try {
            $result = Http::timeout($timeout)
                ->withHeaders($headers)
                ->$method($url, $data)
                ->throw()
                ->json();

            if ($result['resp-code'] != '00') {
                throw new LarapayException($this->translateStatus($result['resp-code']));
            }

            return $result;
        } catch (RequestException $e) {
            throw new LarapayException($e->getMessage());
        } catch (ConnectionException $e) {
            throw new LarapayException($this->translateStatus('connection-exception'));
        }
    }

    protected function sign(array $params)
    {
        return hash_hmac('sha256', implode('*', $params), hex2bin($this->config['encrypt_key']));
    }
}
