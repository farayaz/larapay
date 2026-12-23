<?php

namespace Farayaz\Larapay\Gateways\Test;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\Payment;
use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Enums\NextAction;
use Farayaz\Larapay\Enums\PaymentStatus;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Gateways\GatewayAbstract;
use Farayaz\Larapay\Interfaces\AcceptsOrders;
use Farayaz\Larapay\Interfaces\CancelsPayments;
use Farayaz\Larapay\Interfaces\CreatesPayments;
use Farayaz\Larapay\Interfaces\Gateway;
use Farayaz\Larapay\Interfaces\RedirectsPayments;
use Farayaz\Larapay\Interfaces\RefundsPayments;
use Farayaz\Larapay\Interfaces\UpdatesOrders;
use Farayaz\Larapay\Interfaces\VerifiesPayments;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\View;

class Test extends GatewayAbstract implements AcceptsOrders, CancelsPayments, CreatesPayments, Gateway, RedirectsPayments, RefundsPayments, UpdatesOrders, VerifiesPayments
{
    public function cancel(Payment $payment, string $operationId): AdjustmentResult
    {
        return AdjustmentResult::success($operationId, $payment, null, $payment->amount, 'test', PaymentStatus::Canceled);
    }

    public function updateOrder(Payment $payment, Order $order, string $operationId): AdjustmentResult
    {
        return $this->refund($payment, $payment->amount - $order->amount, $operationId, order: $order);
    }

    public function refund(Payment $payment, int $amount, string $operationId, ?string $otp = null, ?Order $order = null): AdjustmentResult
    {
        return AdjustmentResult::success($operationId, $payment, $order, $amount, 'test');
    }

    protected $statuses = [];

    protected $requirements = [];

    public function request(PaymentRequest $request): PaymentResult
    {

        return new PaymentResult(
            token: 'token',
            fee: 0,
            nextAction: NextAction::SubmitForm,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return View::make('larapay::test', [
            'id' => $id,
            'token' => $token,
            'callbackUrl' => $callbackUrl,
        ]);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        if (($request->params['status'] ?? null) !== 'successed') {
            throw new LarapayException($this->translateStatus('failed'));
        }

        return new VerifyResult('successed', '123456******1234', random_int(1000, 9999), random_int(10000000, 99999999), 0);
    }
}
