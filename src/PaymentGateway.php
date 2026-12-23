<?php

namespace Farayaz\Larapay;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\InquiryResult;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\Payment;
use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Data\TransactionListResult;
use Farayaz\Larapay\Data\TransactionQuery;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Enums\Capability;
use Farayaz\Larapay\Exceptions\UnsupportedOperationException;
use Farayaz\Larapay\Services\AdjustmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final readonly class PaymentGateway
{
    private AdjustmentService $adjustments;

    public function __construct(private Interfaces\Gateway $driver)
    {
        $this->adjustments = new AdjustmentService($driver);
    }

    public function supports(Capability|string $capability): bool
    {
        $driver = $this->driver;

        return match (is_string($capability) ? Capability::tryFrom($capability) : $capability) {
            Capability::Eligibility => $driver instanceof Interfaces\ChecksEligibility,
            Capability::Request => $driver instanceof Interfaces\CreatesPayments,
            Capability::Verify => $driver instanceof Interfaces\VerifiesPayments,
            Capability::Redirect => $driver instanceof Interfaces\RedirectsPayments,
            Capability::OrderPayment => $driver instanceof Interfaces\AcceptsOrders,
            Capability::Cancel => $driver instanceof Interfaces\CancelsPayments || $driver instanceof Interfaces\RefundsPayments,
            Capability::CancelItems, Capability::UpdateOrder => $driver instanceof Interfaces\UpdatesOrders || $driver instanceof Interfaces\RefundsPayments,
            Capability::Refund, Capability::PartialRefund => $driver instanceof Interfaces\RefundsPayments,
            Capability::ConfirmRefund => $driver instanceof Interfaces\ConfirmsRefunds,
            Capability::RefundOtp => $driver instanceof Interfaces\SendsRefundOtp,
            Capability::Settle => $driver instanceof Interfaces\SettlesPayments,
            Capability::Revert => $driver instanceof Interfaces\RevertsPayments,
            Capability::Inquiry => $driver instanceof Interfaces\InquiresPayments,
            Capability::TransactionList => $driver instanceof Interfaces\TransactionListableInterface,
            Capability::BulkCheck => $driver instanceof Interfaces\BulkCheckableInterface,
            default => false,
        };
    }

    private function requireCapability(Capability $capability): void
    {
        if (! $this->supports($capability)) {
            throw new UnsupportedOperationException("Gateway does not support {$capability->value}.");
        }
    }

    public function eligibility(int $amount): Data\Eligibility
    {
        $this->requireCapability(Capability::Eligibility);

        return $this->driver->eligibility($amount);
    }

    public function request(PaymentRequest $request): PaymentResult
    {
        $this->requireCapability(Capability::Request);
        $result = $this->driver->request($request);
        if (! $this->supports(Capability::Redirect)) {
            return $result;
        }
        $id = $request->id;
        $callbackUrl = $request->callbackUrl;

        return new PaymentResult($result->token, $result->fee, $result->nextAction, $result->paymentUrl,
            fn () => $this->redirect($id, $result->token, $callbackUrl, $result->paymentUrl));
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): View|RedirectResponse
    {
        $this->requireCapability(Capability::Redirect);

        return $this->driver->redirect($id, $token, $callbackUrl, $paymentUrl);
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $this->requireCapability(Capability::Verify);
        if (! $request->autoSettle) {
            $this->requireCapability(Capability::Settle);
        }

        return $this->driver->verify($request);
    }

    public function settle(TransactionIdentity $transaction): VerifyResult
    {
        $this->requireCapability(Capability::Settle);

        return $this->driver->settle($transaction);
    }

    public function inquiry(TransactionIdentity $transaction): InquiryResult
    {
        $this->requireCapability(Capability::Inquiry);

        return $this->driver->inquiry($transaction);
    }

    public function revert(Payment $payment, string $operationId): AdjustmentResult
    {
        $this->requireCapability(Capability::Revert);

        return $this->adjustments->revert($payment, $operationId);
    }

    public function cancel(Payment $payment, string $operationId, ?string $otp = null): AdjustmentResult
    {
        $this->requireCapability(Capability::Cancel);

        return $this->adjustments->cancel($payment, $operationId, $otp);
    }

    /** @param list<Data\CancelItem> $items */
    public function cancelItems(Payment $payment, array $items, string $operationId, ?string $otp = null): AdjustmentResult
    {
        $this->requireCapability(Capability::CancelItems);

        return $this->adjustments->cancelItems($payment, $items, $operationId, $otp);
    }

    public function updateOrder(Payment $payment, Order $order, string $operationId, ?string $otp = null): AdjustmentResult
    {
        $this->requireCapability(Capability::UpdateOrder);

        return $this->adjustments->updateOrder($payment, $order, $operationId, $otp);
    }

    public function refund(Payment $payment, int $amount, string $operationId, ?string $otp = null): AdjustmentResult
    {
        $this->requireCapability(Capability::Refund);

        return $this->adjustments->refund($payment, $amount, $operationId, $otp);
    }

    public function sendRefundOtp(Payment $payment): void
    {
        $this->requireCapability(Capability::RefundOtp);
        $this->adjustments->validate($payment);
        $this->driver->sendRefundOtp($payment);
    }

    public function confirmRefund(Payment $payment, AdjustmentResult $refund, ?Order $order = null): AdjustmentResult
    {
        $this->requireCapability(Capability::ConfirmRefund);

        return $this->adjustments->confirmRefund($payment, $refund, $order);
    }

    public function bulkCheck(callable $successCallback, callable $unsuccessCallback): void
    {
        $this->requireCapability(Capability::BulkCheck);
        $this->driver->bulkCheck($successCallback, $unsuccessCallback);
    }

    public function transactions(?TransactionQuery $query = null): TransactionListResult
    {
        $this->requireCapability(Capability::TransactionList);

        return $this->driver->listTransactions($query ?? new TransactionQuery);
    }

    public function listTransactions(?TransactionQuery $query = null): TransactionListResult
    {
        return $this->transactions($query);
    }

    public function supportedTransactionFilters(): array
    {
        return $this->supports(Capability::TransactionList) ? $this->driver->supportedTransactionFilters() : [];
    }
}
