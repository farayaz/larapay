<?php

namespace Farayaz\Larapay\Interfaces;

interface Gateway extends CreatesPayments, RedirectsPayments, VerifiesPayments
{
    public function __construct(array $config);
}
