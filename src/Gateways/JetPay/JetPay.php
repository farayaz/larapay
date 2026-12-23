<?php

namespace Farayaz\Larapay\Gateways\JetPay;

use DateTimeImmutable;
use Farayaz\Larapay\Data\AdjustmentResult;
use Farayaz\Larapay\Data\GatewayTransaction;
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
use Farayaz\Larapay\Enums\NextAction;
use Farayaz\Larapay\Enums\OperationStatus;
use Farayaz\Larapay\Enums\PaymentStatus;
use Farayaz\Larapay\Enums\TransactionFilter;
use Farayaz\Larapay\Enums\TransactionStatus;
use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Exceptions\UnknownOutcomeException;
use Farayaz\Larapay\Gateways\GatewayAbstract;
use Farayaz\Larapay\Interfaces\BulkCheckableInterface;
use Farayaz\Larapay\Interfaces\ConfirmsRefunds;
use Farayaz\Larapay\Interfaces\CreatesPayments;
use Farayaz\Larapay\Interfaces\Gateway;
use Farayaz\Larapay\Interfaces\InquiresPayments;
use Farayaz\Larapay\Interfaces\RedirectsPayments;
use Farayaz\Larapay\Interfaces\RefundsPayments;
use Farayaz\Larapay\Interfaces\SendsRefundOtp;
use Farayaz\Larapay\Interfaces\TransactionListableInterface;
use Farayaz\Larapay\Interfaces\VerifiesPayments;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\View;
use Throwable;

class JetPay extends GatewayAbstract implements BulkCheckableInterface, ConfirmsRefunds, CreatesPayments, Gateway, InquiresPayments, RedirectsPayments, RefundsPayments, SendsRefundOtp, TransactionListableInterface, VerifiesPayments
{
    private readonly Client $client;

    public function __construct(array $config)
    {
        parent::__construct($config);
        $this->client = new Client($config);
    }

    private const INQUIRY_ATTEMPTS = 4;

    private const INQUIRY_DELAY_MICROSECONDS = 1_500_000;

    private const ORDER_NOT_FOUND = 700003;

    protected $requirements = [
        'username',
        'password',
        'terminal_id',
        'credit_id',
    ];

    public function request(PaymentRequest $request): PaymentResult
    {
        $amount = $request->amount;
        $nationalId = $this->requiredString($request->customer?->nationalId, 'کد ملی الزامی است');

        $balance = $this->client->call('get', 'account-balance', [
            'nationalCode' => $nationalId,
        ]);

        $requestId = $this->requiredString($balance['requestId'] ?? null, 'شناسه درخواست دریافت نشد');
        $creditId = (string) $this->config['credit_id'];
        $credit = collect($balance['credits'] ?? [])->first(
            fn ($credit) => (string) ($credit['credit_info']['credit_id'] ?? '') === $creditId
        );

        if (! $credit) {
            throw new LarapayException('جت‌پی: اعتبار تنظیم‌شده یافت نشد.');
        }

        if (($credit['credit_balance'] ?? 0) < $amount) {
            throw new LarapayException(
                'جت‌پی: عدم موجودی کافی. موجودی: ' . number_format($credit['credit_balance'] ?? 0) . ' ریال'
            );
        }

        $this->client->call('post', 'send-otp', [
            'nationalCode' => $nationalId,
            'requestId' => $requestId,
            'creditId' => $creditId,
            'amount' => $amount,
        ]);

        return new PaymentResult(
            token: $requestId,
            fee: 0,
            nextAction: NextAction::EnterOtp,
        );
    }

    public function redirect(int|string $id, string $token, string $callbackUrl, ?string $paymentUrl = null): ViewContract|RedirectResponse
    {
        return View::make('larapay::otp', compact('callbackUrl'));
    }

    public function verify(VerifyRequest $request): VerifyResult
    {
        $amount = $request->amount;
        $nationalId = $this->requiredString($request->customer?->nationalId, 'کد ملی الزامی است');
        $token = $request->transaction->token;
        $params = $request->params;

        $requestId = $this->requiredString($token, 'شناسه درخواست دریافت نشد');
        $creditId = (string) $this->config['credit_id'];
        $otp = $this->requiredString($params['otp'] ?? null, 'کد یکبار مصرف الزامی است');

        $purchase = $this->client->call('post', 'purchase', [
            'nationalCode' => $nationalId,
            'amount' => $amount,
            'requestId' => $requestId,
            'creditId' => $creditId,
            'otp' => $otp,
        ]);
        $referenceNumber = $this->requiredString(
            $purchase['referenceNumber'] ?? null,
            'شماره مرجع تراکنش دریافت نشد'
        );

        $this->waitForStatus($referenceNumber, 'PURCHASE', 'COMPLETED');

        $this->client->call('post', 'confirm', [
            'referenceNumber' => $referenceNumber,
        ]);

        $this->waitForStatus($referenceNumber, 'CONFIRM', 'CONFIRMED');

        return new VerifyResult(
            result: 'CONFIRMED',
            card: null,
            trackingCode: $referenceNumber,
            referenceId: $referenceNumber,
            fee: 0,
        );
    }

    public function listTransactions(TransactionQuery $query): TransactionListResult
    {
        $this->validateTransactionQuery($query);

        $result = $this->client->call('get', 'transaction-list', array_filter([
            'page' => $query->page,
            'size' => $query->size,
            'fromDate' => $query->fromDate?->format('Y-m-d'),
            'toDate' => $query->toDate?->format('Y-m-d'),
            'totalAmount' => $query->amount,
            'nationalCode' => $query->nationalId,
            'status' => $query->status === null ? null : match (strtoupper(trim(
                $query->status instanceof TransactionStatus ? $query->status->value : $query->status
            ))) {
                'COMPLETED', 'SUCCESS' => 'SUCCESS',
                'FAILED' => 'FAILED',
                'PENDING', 'PROCESSING' => 'PROCESSING',
                'REFUNDED', 'REFUND_SUCCESS' => 'REFUND_SUCCESS',
                'REFUND_FAILED' => 'REFUND_FAILED',
                default => throw new LarapayException('جت‌پی: فیلتر وضعیت پشتیبانی نمی‌شود.'),
            },
        ], fn (mixed $value): bool => $value !== null && $value !== ''), timeout: 30);

        $items = [];
        $list = is_array($result['list'] ?? null) ? $result['list'] : [];
        foreach ($list as $item) {
            if (! is_array($item)) {
                continue;
            }

            $requestId = $this->requiredString($item['requestId'] ?? null, 'شناسه درخواست تراکنش دریافت نشد');
            $referenceNumber = $this->nullableString($item['referenceNumber'] ?? null);
            $rawStatus = $this->nullableString($item['status'] ?? null) ?? '';

            $items[] = new GatewayTransaction(
                identity: new TransactionIdentity(
                    token: $requestId,
                    referenceId: $referenceNumber,
                ),
                status: $this->normalizeTransactionStatus($rawStatus),
                amount: is_numeric($item['totalAmount'] ?? null) ? (int) $item['totalAmount'] : null,
                rawStatus: $rawStatus,
                nationalId: $this->nullableString($item['nationalCode'] ?? null),
                createdAt: $this->parseDate($item['createdAt'] ?? null),
                raw: $item,
            );
        }

        return new TransactionListResult(
            items: $items,
            total: is_numeric($result['total'] ?? null) ? (int) $result['total'] : count($items),
            page: $query->page,
            size: $query->size,
        );
    }

    public function bulkCheck(callable $successCallback, callable $unsuccessCallback): void
    {
        $query = new TransactionQuery(
            size: 10,
            fromDate: new DateTimeImmutable('-30 days'),
            toDate: new DateTimeImmutable,
        );
        $processed = 0;

        do {
            $page = $this->listTransactions($query);
            $processed += count($page->items);

            foreach ($page->items as $transaction) {
                if ($transaction->status === TransactionStatus::Completed) {
                    $successCallback($transaction->identity, [
                        'result' => $transaction->rawStatus,
                        'card' => null,
                        'tracking_code' => $transaction->identity->referenceId,
                        'reference_id' => $transaction->identity->referenceId,
                        'amount' => $transaction->amount,
                        'fee' => 0,
                    ]);
                } elseif ($transaction->status === TransactionStatus::Failed) {
                    $unsuccessCallback($transaction->identity);
                }
            }

            $query = $query->forPage($query->page + 1);
        } while ($page->items !== [] && $processed < $page->total);
    }

    /**
     * @return list<TransactionFilter>
     */
    public function supportedTransactionFilters(): array
    {
        return [
            TransactionFilter::DateRange,
            TransactionFilter::NationalId,
            TransactionFilter::Amount,
            TransactionFilter::Status,
        ];
    }

    private function validateTransactionQuery(TransactionQuery $query): void
    {
        if ($query->cardNumber !== null) {
            throw new LarapayException('جت‌پی: جستجوی تراکنش بر اساس شماره کارت پشتیبانی نمی‌شود.');
        }

        if (
            $query->status === TransactionStatus::Unknown
            || (is_string($query->status) && strtoupper(trim($query->status)) === 'UNKNOWN')
        ) {
            throw new LarapayException('جت‌پی: فیلتر وضعیت نامشخص پشتیبانی نمی‌شود.');
        }

        if (
            $query->fromDate !== null
            && $query->toDate !== null
            && ($query->toDate->getTimestamp() - $query->fromDate->getTimestamp()) > (31 * 86_400)
        ) {
            throw new LarapayException('جت‌پی: بازه دریافت لیست تراکنش‌ها نمی‌تواند بیشتر از یک ماه باشد.');
        }
    }

    private function normalizeTransactionStatus(string $status): TransactionStatus
    {
        return match (strtoupper(trim($status))) {
            'SUCCESS', 'CONFIRMED', 'COMPLETED', 'تایید شده', 'تأیید شده', 'خرید تایید شده', 'خرید تأیید شده', 'موفق' => TransactionStatus::Completed,
            'FAILED', 'ناموفق', 'خرید ناموفق' => TransactionStatus::Failed,
            'REFUND_FAILED', 'استرداد ناموفق' => TransactionStatus::Unknown,
            'PROCESSING', 'PENDING', 'RETRY', 'در حال پردازش', 'ارسال کد' => TransactionStatus::Pending,
            'REFUND_SUCCESS', 'REFUNDED', 'مسترد شده', 'برگشت خورده' => TransactionStatus::Refunded,
            default => TransactionStatus::Unknown,
        };
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        $value = $this->nullableString($value);
        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function reference(TransactionIdentity $transaction): string
    {
        return $this->requiredString($transaction->referenceId, 'شماره مرجع الزامی است');
    }

    private function history(TransactionIdentity $transaction): array
    {
        $history = $this->client->call('get', 'inquiry', ['referenceNumber' => $this->reference($transaction)]);

        $rows = $history['records'] ?? $history;
        if (! is_array($rows)) {
            throw new UnknownOutcomeException('Invalid JetPay history.');
        }
        $entries = isset($rows[0]['step']) ? $rows : collect($rows)->flatten(1)->all();
        foreach ($entries as $entry) {
            if (! is_array($entry) || ! isset($entry['step'], $entry['status'])) {
                throw new UnknownOutcomeException('Invalid JetPay history entry.');
            }
        }

        return array_values($entries);
    }

    private function amount(mixed $value): ?int
    {
        if (! is_scalar($value) || ! preg_match('/^(\d+)(?:\.0+)?$/D', (string) $value, $matches)) {
            return null;
        }

        return filter_var($matches[1], FILTER_VALIDATE_INT) ?: null;
    }

    public function inquiry(TransactionIdentity $transaction): InquiryResult
    {
        $steps = $this->history($transaction);
        $purchase = null;
        $refunded = 0;
        $confirmed = false;
        foreach ($steps as $entry) {
            if ($entry['step'] === 'PURCHASE' && $entry['status'] === 'COMPLETED') {
                $purchase = $this->amount($entry['amount'] ?? null);
            }
            if ($entry['step'] === 'CONFIRM' && $entry['status'] === 'CONFIRMED') {
                $confirmed = true;
            }
            if ($entry['step'] === 'REFUND_CONFIRM' && $entry['status'] === 'CONFIRMED') {
                $amount = $this->amount($entry['amount'] ?? null);
                if (! $amount) {
                    $purchase = null;
                    break;
                }
                $refunded += $amount;
            }
        }
        $last = $steps[array_key_last($steps)] ?? [];
        $raw = $last['status'] ?? 'UNKNOWN';
        $status = match (true) {
            $raw === 'FAILED' && in_array($last['step'], ['PURCHASE', 'CONFIRM'], true) => PaymentStatus::Failed,
            in_array($raw, ['PENDING', 'PROCESSING', 'RETRY', 'REFUNDED'], true) => PaymentStatus::Pending,
            ! $confirmed || ! $purchase || $refunded > $purchase => PaymentStatus::Unknown,
            $refunded === $purchase => PaymentStatus::Refunded,
            $refunded > 0 => PaymentStatus::PartiallyRefunded,
            default => PaymentStatus::Settled,
        };

        return new InquiryResult($status, $purchase && $refunded <= $purchase ? $purchase - $refunded : null, $raw, $transaction->referenceId);
    }

    public function sendRefundOtp(Payment $payment): void
    {
        $result = $this->client->call('post', 'send-refund-otp', [
            'sourceReferenceNumber' => $this->reference($payment->transaction),
            'nationalCode' => $this->requiredString($payment->customer?->nationalId, 'کد ملی الزامی است'),
        ]);
        if (($result['success'] ?? false) !== true) {
            throw new LarapayException('ارسال رمز استرداد ناموفق بود');
        }
    }

    public function refund(Payment $payment, int $amount, string $operationId, ?string $otp = null, ?Order $order = null): AdjustmentResult
    {
        $source = $this->reference($payment->transaction);
        $data = ['referenceNumber' => $source, 'amount' => $amount, 'nationalCode' => $this->requiredString($payment->customer?->nationalId, 'کد ملی الزامی است')];
        if ($otp !== null) {
            $data['otp'] = $otp;
        }
        $result = $this->client->call('post', 'refund', $data);
        $id = $this->nullableString($result['transactionId'] ?? null);
        if (! $id || ! isset($result['status']) || isset($result['creditInfo']['refundAmount']) && $this->amount($result['creditInfo']['refundAmount']) !== $amount) {
            throw new UnknownOutcomeException('Invalid JetPay refund response.');
        }
        $status = match ($result['status'] ?? '') {
            'FAILED' => OperationStatus::Failed,
            'REFUNDED' => OperationStatus::RequiresConfirmation,
            default => OperationStatus::Pending,
        };

        return new AdjustmentResult($operationId, $status, $amount, $id, sourceReferenceId: $source, proposedOrder: $order);
    }

    public function confirmRefund(Payment $payment, AdjustmentResult $refund, ?Order $order = null): AdjustmentResult
    {
        $source = $this->reference($payment->transaction);
        $steps = $this->history($payment->transaction);
        $requests = array_filter($steps, fn ($entry) => $entry['step'] === 'REFUND');
        $index = array_key_last($requests);
        if ($index === null) {
            return $refund;
        }
        $entry = $requests[$index];
        $id = $entry['transactionId'] ?? $entry['refundTransactionId'] ?? null;
        // A historical refund without a matching identifier is ambiguous on a repeated return.
        if (($id !== null && (string) $id !== $refund->referenceId) || ($id === null && (count($requests) > 1 || $payment->status === PaymentStatus::PartiallyRefunded)) || $this->amount($entry['amount'] ?? null) !== $refund->amount) {
            throw new UnknownOutcomeException('Cannot correlate JetPay refund.');
        }
        if ($entry['status'] === 'FAILED') {
            return new AdjustmentResult($refund->operationId, OperationStatus::Failed, $refund->amount, $refund->referenceId);
        }
        if ($entry['status'] !== 'REFUNDED') {
            return $refund;
        }
        $confirmation = collect(array_slice($steps, $index + 1))->last(fn ($step) => $step['step'] === 'REFUND_CONFIRM');
        if ($confirmation) {
            if ($confirmation['status'] === 'CONFIRMED') {
                if ($this->amount($confirmation['amount'] ?? null) !== $refund->amount) {
                    throw new UnknownOutcomeException('Unexpected JetPay confirmation amount.');
                }

                return AdjustmentResult::success($refund->operationId, $payment, $order, $refund->amount, $refund->referenceId);
            }
            if ($confirmation['status'] === 'FAILED') {
                return new AdjustmentResult($refund->operationId, OperationStatus::Failed, $refund->amount, $refund->referenceId);
            }
        } elseif (! $refund->confirmationSent) {
            $response = $this->client->call('post', 'confirm-refund', ['referenceNumber' => $source, 'refundTransactionId' => $refund->referenceId]);
            if (! isset($response['status'])) {
                throw new UnknownOutcomeException('Invalid refund confirmation.');
            }
            if ($response['status'] === 'FAILED') {
                return new AdjustmentResult($refund->operationId, OperationStatus::Failed, $refund->amount, $refund->referenceId);
            }
        }

        return new AdjustmentResult($refund->operationId, OperationStatus::Pending, $refund->amount, $refund->referenceId, sourceReferenceId: $source, proposedOrder: $order, confirmationSent: true);
    }

    private function waitForStatus(string $referenceNumber, string $step, string $expectedStatus): void
    {
        for ($attempt = 0; $attempt < self::INQUIRY_ATTEMPTS; $attempt++) {
            try {
                $inquiry = $this->history(new TransactionIdentity(referenceId: $referenceNumber));
                $item = collect($inquiry)->last(fn ($entry) => $entry['step'] === $step);
            } catch (LarapayException $exception) {
                if ($exception->getCode() !== self::ORDER_NOT_FOUND || $attempt + 1 >= self::INQUIRY_ATTEMPTS) {
                    throw $exception;
                }

                $item = null;
            }

            $status = $item['status'] ?? null;
            if ($status === $expectedStatus) {
                return;
            }

            if ($status === 'FAILED') {
                throw new LarapayException("جت‌پی: عملیات {$step} ناموفق بود");
            }

            if ($attempt + 1 < self::INQUIRY_ATTEMPTS) {
                usleep(self::INQUIRY_DELAY_MICROSECONDS);
            }
        }

        throw new LarapayException("جت‌پی: عملیات {$step} هنوز نهایی نشده است");
    }

    private function requiredString(mixed $value, string $message): string
    {
        if (empty($value) || (! is_string($value) && ! is_int($value))) {
            throw new LarapayException('جت‌پی: ' . $message);
        }

        return (string) $value;
    }
}
