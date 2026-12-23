<?php

namespace Farayaz\Larapay\Services;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\Payment;
use Farayaz\Larapay\Enums\OperationStatus;
use Farayaz\Larapay\Enums\PaymentStatus;
use Farayaz\Larapay\Exceptions\InvalidOrderException;
use Farayaz\Larapay\Exceptions\UnknownOutcomeException;
use Farayaz\Larapay\Exceptions\UnsupportedOperationException;
use Farayaz\Larapay\Interfaces\CancelsPayments;
use Farayaz\Larapay\Interfaces\Gateway;
use Farayaz\Larapay\Interfaces\RefundsPayments;
use Farayaz\Larapay\Interfaces\UpdatesOrders;

final readonly class AdjustmentService
{
    public function __construct(private Gateway $driver) {}

    public function validate(Payment $payment): void
    {
        if (! in_array($payment->status, [PaymentStatus::Settled, PaymentStatus::PartiallyRefunded], true) || $payment->amount <= 0) {
            throw new InvalidOrderException('Payment is not adjustable.');
        }
    }

    private function execute(Payment $payment, string $operationId, int $amount, callable $send, ?AdjustmentResult $pending = null): AdjustmentResult
    {
        if (trim($operationId) === '' || $amount < 1 || $amount > $payment->amount) {
            throw new InvalidOrderException('Invalid operation ID or adjustment amount.');
        }
        try {
            return $send();
        } catch (UnknownOutcomeException) {
            return new AdjustmentResult(
                $operationId, OperationStatus::Unknown, $amount,
                referenceId: $pending?->referenceId,
                sourceReferenceId: $payment->transaction->referenceId,
                proposedOrder: $pending?->proposedOrder,
                confirmationSent: $pending?->confirmationSent ?? false,
            );
        }
    }

    public function revert(Payment $payment, string $operationId): AdjustmentResult
    {
        if ($payment->status !== PaymentStatus::Verified) {
            throw new InvalidOrderException('Only verified payments may be reverted.');
        }

        return $this->execute($payment, $operationId, $payment->amount, fn () => $this->driver->revert($payment, $operationId));
    }

    public function cancel(Payment $payment, string $operationId, ?string $otp): AdjustmentResult
    {
        $this->validate($payment);
        if ($this->driver instanceof CancelsPayments) {
            return $this->execute($payment, $operationId, $payment->amount, fn () => $this->driver->cancel($payment, $operationId));
        }
        if (! $this->driver instanceof RefundsPayments) {
            throw new UnsupportedOperationException('Full cancellation is unavailable.');
        }

        return $this->refund($payment, $payment->amount, $operationId, $otp);
    }

    public function cancelItems(Payment $payment, array $items, string $operationId, ?string $otp): AdjustmentResult
    {
        $order = ($payment->order ?? throw new InvalidOrderException('Missing current order.'))->without($items);

        return $order ? $this->updateOrder($payment, $order, $operationId, $otp) : $this->cancel($payment, $operationId, $otp);
    }

    public function updateOrder(Payment $payment, Order $order, string $operationId, ?string $otp): AdjustmentResult
    {
        $this->validate($payment);
        $order->assertReductionOf($payment->order ?? throw new InvalidOrderException('Missing current order.'));
        $amount = $payment->amount - $order->amount;

        return $this->execute($payment, $operationId, $amount, fn () => $this->driver instanceof UpdatesOrders
        ? $this->driver->updateOrder($payment, $order, $operationId)
        : $this->driver->refund($payment, $amount, $operationId, $otp, $order));
    }

    public function refund(Payment $payment, int $amount, string $operationId, ?string $otp): AdjustmentResult
    {
        $this->validate($payment);

        return $this->execute($payment, $operationId, $amount, fn () => $this->driver->refund($payment, $amount, $operationId, $otp));
    }

    public function confirmRefund(Payment $payment, AdjustmentResult $refund, ?Order $order): AdjustmentResult
    {
        $this->validate($payment);
        if (! in_array($refund->status, [OperationStatus::Pending, OperationStatus::RequiresConfirmation], true) || ! $refund->referenceId || $payment->transaction->referenceId !== $refund->sourceReferenceId) {
            throw new InvalidOrderException('Invalid pending refund.');
        }
        $order ??= $refund->proposedOrder;
        if ($order) {
            $order->assertReductionOf($payment->order ?? throw new InvalidOrderException('Missing current order.'));
            if ($payment->amount - $order->amount !== $refund->amount) {
                throw new InvalidOrderException('Refund amount mismatch.');
            }
        }

        return $this->execute(
            $payment, $refund->operationId, $refund->amount,
            fn () => $this->driver->confirmRefund($payment, $refund, $order),
            $refund,
        );
    }
}
