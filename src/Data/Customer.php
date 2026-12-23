<?php

namespace Farayaz\Larapay\Data;

final readonly class Customer
{
    public function __construct(
        public ?string $mobile = null,
        public ?string $nationalId = null,
        public ?string $name = null,
        public ?string $email = null,
    ) {}
}
