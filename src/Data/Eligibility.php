<?php

namespace Farayaz\Larapay\Data;

final readonly class Eligibility
{
    public function __construct(public bool $eligible, public ?string $title, public ?string $description) {}
}
