<?php

namespace Farayaz\Larapay\Gateways\Vibe;

use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Gateways\GatewayAbstract;
use Farayaz\Larapay\Interfaces\AcceptsOrders;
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
use Ramsey\Uuid\Uuid;

class Vibe extends GatewayAbstract implements AcceptsOrders, CreatesPayments, Gateway, RedirectsPayments, VerifiesPayments
{
    protected $requirements = ['api_key'];

    private const BASE_URL = 'https://credit.vibe.ir/merchants/api/v1/orders';

    public function request(PaymentRequest $request): PaymentResult
    {
        $id = $request->id;
        $amount = $request->amount;
        $callbackUrl = $request->callbackUrl;

        $orderId = Uuid::isValid((string) $id)
            ? (string) $id
            : Uuid::uuid5(Uuid::NAMESPACE_DNS, 'larapay:vibe:' . $id)->toString();

        $order = $this->post('/', [
            'order_id' => $orderId,
            'cart_amount' => $amount,
            'callback_url' => $callbackUrl,
            'data' => OrderMapper::map($request),
        ]);

        $paymentUrl = $order['payment_url'] ?? null;
        if (! is_string($paymentUrl) || ! str_starts_with($paymentUrl, 'https://')) {
            throw new LarapayException('لینک پرداخت معتبر از وایب دریافت نشد.');
        }

        return new PaymentResult(
            token: $orderId,
            fee: 0,
            paymentUrl: $paymentUrl,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return Redirect::to('https://vibe.ir/credit-payment?t=' . rawurlencode($token));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $token = $request->transaction->token;
        $params = $request->params;

        if (($params['ref_id'] ?? null) !== $token) {
            throw new LarapayException($this->translateStatus('id-mismatch'));
        }
        if (($params['result'] ?? null) !== 'OK') {
            throw new LarapayException($this->translateStatus('failed'));
        }

        $result = $this->post('/verify', ['ref_id' => $token]);
        if (($result['status'] ?? false) !== true) {
            throw new LarapayException($result['message'] ?? $this->translateStatus('failed'));
        }

        return new VerifyResult(
            result: 'OK',
            card: null,
            trackingCode: $token,
            referenceId: $token,
            fee: 0,
        );
    }

    private function post(string $path, array $data): array
    {
        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->asJson()
                ->withHeaders(['X-API-Key' => $this->config['api_key']])
                ->post(self::BASE_URL . $path, $data)
                ->throw()
                ->json();

            if (! is_array($response)) {
                throw new LarapayException('پاسخ نامعتبر از سرویس وایب دریافت شد.');
            }

            return $response;
        } catch (RequestException $exception) {
            $message = $exception->response->json('detail');
            throw new LarapayException(is_string($message) ? $message : $exception->getMessage(), 0, $exception);
        } catch (ConnectionException $exception) {
            throw new LarapayException($this->translateStatus('connection-exception'), 0, $exception);
        }
    }
}
