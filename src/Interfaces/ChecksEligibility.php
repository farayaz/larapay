<?php

namespace Farayaz\Larapay\Interfaces;

use Farayaz\Larapay\Data\Eligibility;

interface ChecksEligibility
{
    public function eligibility(int $amount): Eligibility;
}
