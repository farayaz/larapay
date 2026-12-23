<?php

namespace Farayaz\Larapay\Gateways\SnappPay;

use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\Eligibility;
use Farayaz\Larapay\Data\InquiryResult;
use Farayaz\Larapay\Data\Order;
use Farayaz\Larapay\Data\Payment;
use Farayaz\Larapay\Data\PaymentRequest;
use Farayaz\Larapay\Data\PaymentResult;
use Farayaz\Larapay\Data\TransactionIdentity;
use Farayaz\Larapay\Data\VerifyRequest;
use Farayaz\Larapay\Data\VerifyResult;
use Farayaz\Larapay\Enums\PaymentStatus;
use Farayaz\Larapay\Exceptions\InvalidOrderException;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Exceptions\UnknownOutcomeException;
use Farayaz\Larapay\Interfaces\AcceptsOrders;
use Farayaz\Larapay\Interfaces\CancelsPayments;
use Farayaz\Larapay\Interfaces\ChecksEligibility;
use Farayaz\Larapay\Interfaces\CreatesPayments;
use Farayaz\Larapay\Interfaces\Gateway;
use Farayaz\Larapay\Interfaces\InquiresPayments;
use Farayaz\Larapay\Interfaces\RedirectsPayments;
use Farayaz\Larapay\Interfaces\RevertsPayments;
use Farayaz\Larapay\Interfaces\SettlesPayments;
use Farayaz\Larapay\Interfaces\UpdatesOrders;
use Farayaz\Larapay\Interfaces\VerifiesPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;

final readonly class SnappPay implements AcceptsOrders, CancelsPayments, ChecksEligibility, CreatesPayments, Gateway, InquiresPayments, RedirectsPayments, RevertsPayments, SettlesPayments, UpdatesOrders, VerifiesPayments
{
    private Client $client;

    public function __construct(private array $config)
    {
        foreach (['username', 'password', 'client_id', 'client_secret'] as $key) {
            if (trim((string) ($config[$key] ?? '')) === '') {
                throw new LarapayException("SnappPay requires $key.");
            }
        }
        $this->client = new Client($config);
    }

    public function eligibility(int $amount): Eligibility
    {
        if ($amount < 1) {
            throw new InvalidOrderException('Amount must be positive.');
        }
        $query = ['amount' => $amount];
        if ($methods = $this->config['forcedPaymentMethodTypes'] ?? []) {
            if (! is_array($methods) || array_diff($methods, ['INSTALLMENT', 'FINANCING', 'POSTPAID'])) {
                throw new LarapayException('Invalid payment methods.');
            }
            $query['paymentMethodTypes'] = implode(',', $methods);
        }
        $offer = $this->client->call('eligible', $query);

        return new Eligibility(($offer['eligible'] ?? false) === true, $offer['title_message'] ?? null, $offer['description'] ?? null);
    }

    public function request(PaymentRequest $request): PaymentResult
    {
        $payload = OrderMapper::map($request->order ?? throw new InvalidOrderException('SnappPay requires an order.'));
        if (! preg_match('/^(?:0|\+98)?(9\d{9})$/D', $request->customer?->mobile ?? '', $matches)) {
            throw new LarapayException('Invalid SnappPay mobile.');
        }
        $offer = $this->eligibility($request->amount);
        if (! $offer->eligible) {
            throw new LarapayException($offer->description ?: 'قابل پرداخت با اسنپ‌پی نیست');
        }
        if ($methods = $this->config['forcedPaymentMethodTypes'] ?? []) {
            $payload['forcedPaymentMethodTypes'] = $methods;
        }
        $response = $this->client->call('token', $payload + [
            'mobile' => '+98' . $matches[1],
            'returnURL' => $request->callbackUrl,
            'transactionId' => (string) $request->id,
        ]);
        $url = $response['paymentPageUrl'] ?? '';
        $this->validateUrl($url);

        return new PaymentResult($response['paymentToken'] ?? '', paymentUrl: $url);
    }

    private function validateUrl(?string $url): void
    {
        if (! $url || ! str_starts_with($url, 'https://') || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new LarapayException('Invalid SnappPay paymentPageUrl.');
        }
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): RedirectResponse
    {
        $this->validateUrl($paymentUrl);

        return Redirect::away($paymentUrl);
    }

    private function credentials(TransactionIdentity $transaction): array
    {
        if (trim((string) $transaction->token) === '') {
            throw new LarapayException('Missing SnappPay payment token.');
        }

        return ['paymentToken' => $transaction->token];
    }

    private function reference(array $response, TransactionIdentity $transaction): string
    {
        $id = $response['transactionId'] ?? null;
        $reference = is_int($id) || is_string($id) ? (string) $id : '';
        if ($reference === '' || ($transaction->id !== null && (string) $transaction->id !== $reference)) {
            throw new UnknownOutcomeException('Unexpected SnappPay transaction ID.');
        }

        return $reference;
    }

    public function inquiry(TransactionIdentity $transaction): InquiryResult
    {
        $data = $this->client->call('status', $this->credentials($transaction));
        $status = $data['status'] ?? '';
        $amount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_INT);
        if ($amount === false || $amount < 0) {
            throw new UnknownOutcomeException('Invalid SnappPay status amount.');
        }

        return new InquiryResult(match ($status) {
            'VERIFY' => PaymentStatus::Verified,
            'SETTLE' => PaymentStatus::Settled,
            'CANCEL' => PaymentStatus::Canceled,
            'REVERT' => PaymentStatus::Reverted,
            'PENDING' => PaymentStatus::Pending,
            default => PaymentStatus::Unknown,
        }, $amount, $status, $this->reference($data, $transaction));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $transaction = $request->transaction;
        $id = $request->params['transactionId'] ?? null;
        $amount = $request->params['amount'] ?? null;
        if ((! is_string($id) && ! is_int($id)) || (string) $id !== (string) $transaction->id
            || (! is_string($amount) && ! is_int($amount)) || (string) $amount !== (string) $request->amount
            || ($request->params['state'] ?? null) !== 'OK') {
            throw new LarapayException('Invalid SnappPay callback.');
        }
        try {
            $reference = $this->reference($this->client->call('verify', $this->credentials($transaction)), $transaction);
        } catch (UnknownOutcomeException $e) {
            $state = $this->inquiry($transaction);
            if ($state->amount !== $request->amount) {
                throw $e;
            }
            $reference = match ($state->status) {
                PaymentStatus::Verified => $state->referenceId,
                PaymentStatus::Pending => $this->reference($this->client->call('verify', $this->credentials($transaction)), $transaction),
                default => throw $e,
            };
        }

        return $request->autoSettle ? $this->settle($transaction, $request->amount) : new VerifyResult('VERIFY', null, $reference, $reference, 0, PaymentStatus::Verified);
    }

    public function settle(TransactionIdentity $transaction, ?int $expectedAmount = null): VerifyResult
    {
        $payload = $this->credentials($transaction);
        try {
            $reference = $this->reference($this->client->call('settle', $payload), $transaction);
        } catch (LarapayException $e) {
            $state = $this->inquiry($transaction);
            if ($expectedAmount !== null && $state->amount !== $expectedAmount) {
                throw new UnknownOutcomeException('Unexpected settlement amount.');
            }
            $reference = match ($state->status) {
                PaymentStatus::Settled => $state->referenceId,
                PaymentStatus::Verified => $this->reference($this->client->call('settle', $payload), $transaction),
                default => throw $e,
            };
        }

        return new VerifyResult('OK', null, $reference, $reference, 0);
    }

    private function change(string $action, Payment $payment, string $operationId, PaymentStatus $status, ?Order $order = null): AdjustmentResult
    {
        $transaction = $payment->transaction;
        $payload = $this->credentials($transaction);
        if ($order) {
            $payload += OrderMapper::map($order);
        }
        $reference = $this->reference($this->client->call($action, $payload), $transaction);

        return AdjustmentResult::success($operationId, $payment, $order, $payment->amount - ($order?->amount ?? 0), $reference, $status);
    }

    public function revert(Payment $payment, string $operationId): AdjustmentResult
    {
        return $this->change('revert', $payment, $operationId, PaymentStatus::Reverted);
    }

    public function cancel(Payment $payment, string $operationId): AdjustmentResult
    {
        return $this->change('cancel', $payment, $operationId, PaymentStatus::Canceled);
    }

    public function updateOrder(Payment $payment, Order $order, string $operationId): AdjustmentResult
    {
        return $this->change('update', $payment, $operationId, PaymentStatus::PartiallyRefunded, $order);
    }
}
