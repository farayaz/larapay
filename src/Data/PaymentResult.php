<?php

namespace Farayaz\Larapay\Data;

use Closure;
use Farayaz\Larapay\Enums\NextAction;
use Farayaz\Larapay\Exceptions\LarapayException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final readonly class PaymentResult
{
    public function __construct(
        public string $token,
        public int $fee = 0,
        public NextAction $nextAction = NextAction::Redirect,
        public ?string $paymentUrl = null,
        private ?Closure $redirector = null,
    ) {
        if (trim($token) === '') {
            throw new LarapayException('Missing payment token.');
        }
    }

    public function redirect(): View|RedirectResponse
    {
        if (! $this->redirector) {
            throw new LarapayException('No redirect available.');
        }

        return ($this->redirector)();
    }
}
