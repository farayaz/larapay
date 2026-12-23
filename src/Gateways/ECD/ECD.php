<?php

namespace Farayaz\Larapay\Gateways\ECD;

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

class ECD extends GatewayAbstract implements CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $url = 'https://ecd.shaparak.ir/ipg_ecd/';

    protected $statuses = [];

    protected $requirements = ['terminal_number', 'hash_key'];

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $data = [
            'TerminalNumber' => $this->config['terminal_number'],
            'BuyID' => $id,
            'Amount' => $amount,
            'Date' => Date::now()->format('Y/m/d'),
            'Time' => Date::now()->format('H:i'),
            'RedirectURL' => $callbackUrl,
        ];
        $data['CheckSum'] = sha1(implode('', array_values($data)) . $this->config['hash_key']);
        $data['Language'] = 'fa';

        $result = $this->_request('PayRequest', $data);
        if (! empty($result['ErrorCode'])) {
            throw new LarapayException($this->translateStatus($result['ErrorDescription']));
        }

        return new PaymentResult(
            token: $result['Res'],
            fee: 0,
            nextAction: NextAction::SubmitForm,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        $action = $this->url . 'PayStart';
        $fields = [
            'Token' => $token,
        ];

        return View::make('larapay::redirector', compact('action', 'fields'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $id = $request->transaction->id;
        $amount = $request->amount;
        $token = $request->transaction->token;
        $params = $request->params;

        $default = [
            'State' => null,
            'Amount' => null,
            'ErrorCode' => null,
            'ErrorDescription' => null,
            'ReferenceNumber' => null,
            'TrackingNumber' => null,
            'BuyID' => null,
            'Token' => null,
        ];
        $params = array_merge($default, $params);

        if ($params['Token'] != $token) {
            throw new LarapayException($this->translateStatus('token-mismatch'));
        }
        if ($params['BuyID'] != $id) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }
        if ($params['Amount'] != $amount) {
            throw new LarapayException($this->translateStatus('amount-mismatch'));
        }
        if (! empty($params['ErrorCode'])) {
            throw new LarapayException($this->translateStatus($params['ErrorCode']));
        }

        $data = [
            'Token' => $token,
        ];
        $result = $this->_request('PayConfirmation', $data);
        if (! empty($result['ErrorCode'])) {
            throw new LarapayException($this->translateStatus($result['ErrorDescription']));
        }

        return new VerifyResult(
            result: 'OK',
            card: null,
            trackingCode: $result['TrackingNumber'],
            referenceId: $result['ReferenceNumber'],
            fee: 0,
        );
    }

    private function _request(string $path, array $data = [])
    {
        $url = $this->url . $path;
        try {
            return Http::timeout(10)
                ->withoutVerifying()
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
