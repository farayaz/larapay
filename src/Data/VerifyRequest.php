<?php

namespace Farayaz\Larapay\Data;

use Farayaz\Larapay\Exceptions\LarapayException;

final readonly class VerifyRequest
{
    public function __construct(
        public TransactionIdentity $transaction,
        public int $amount,
        public array $params,
        public ?Customer $customer = null,
        public bool $autoSettle = true,
    ) {
        if ($amount < 1 || trim((string) $transaction->id) === '' || trim((string) $transaction->token) === '') {
            throw new LarapayException('Verification requires id, token and amount.');
        }
    }
}
