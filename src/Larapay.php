<?php

namespace Farayaz\Larapay;

use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Interfaces\Gateway;

final class Larapay
{
    /** @var array<string,class-string<Gateway>> */
    private array $drivers = [
        'asanpardakht' => Gateways\AsanPardakht\AsanPardakht::class,
        'azkivam' => Gateways\Azkivam\Azkivam::class,
        'behpardakht' => Gateways\BehPardakht\BehPardakht::class,
        'bitpay' => Gateways\Bitpay\Bitpay::class,
        'digipay' => Gateways\Digipay\Digipay::class,
        'ecd' => Gateways\ECD\ECD::class,
        'fanavacard' => Gateways\FanavaCard\FanavaCard::class,
        'idpay' => Gateways\IdPay\IdPay::class,
        'irandargah' => Gateways\IranDargah\IranDargah::class,
        'irankish' => Gateways\IranKish\IranKish::class,
        'isipaymentsamin' => Gateways\IsipaymentSamin\IsipaymentSamin::class,
        'jetpay' => Gateways\JetPay\JetPay::class,
        'keepa' => Gateways\Keepa\Keepa::class,
        'mehriran' => Gateways\MehrIran\MehrIran::class,
        'nextpay' => Gateways\NextPay\NextPay::class,
        'omidpay' => Gateways\Omidpay\Omidpay::class,
        'pec' => Gateways\PEC\PEC::class,
        'pep' => Gateways\PEP\PEP::class,
        'pardakhtnovin' => Gateways\PardakhtNovin\PardakhtNovin::class,
        'payping' => Gateways\PayPing\PayPing::class,
        'polam' => Gateways\Polam\Polam::class,
        'refahbeta' => Gateways\RefahBeta\RefahBeta::class,
        'sadad' => Gateways\Sadad\Sadad::class,
        'sadadbnpl' => Gateways\SadadBNPL\SadadBNPL::class,
        'salampay' => Gateways\SalamPay\SalamPay::class,
        'sep' => Gateways\Sep\Sep::class,
        'sepal' => Gateways\Sepal\Sepal::class,
        'sepehrpay' => Gateways\Sepehrpay\Sepehrpay::class,
        'shepa' => Gateways\Shepa\Shepa::class,
        'snapppay' => Gateways\SnappPay\SnappPay::class,
        'tabapay' => Gateways\TabaPay\TabaPay::class,
        'tejaratbajet' => Gateways\TejaratBajet\TejaratBajet::class,
        'test' => Gateways\Test\Test::class,
        'vandar' => Gateways\Vandar\Vandar::class,
        'vibe' => Gateways\Vibe\Vibe::class,
        'vibecustom' => Gateways\VibeCustom\VibeCustom::class,
        'zarinpal' => Gateways\ZarinPal\ZarinPal::class,
        'zibal' => Gateways\Zibal\Zibal::class,

    ];

    /** @param class-string<Gateway> $driver */
    public function extend(string $name, string $driver): void
    {
        if (! is_subclass_of($driver, Gateway::class)) {
            throw new LarapayException('Invalid gateway class.');
        }
        $this->drivers[strtolower($name)] = $driver;
    }

    public function gateway(string $gateway, array $config = []): PaymentGateway
    {
        $driver = $this->drivers[strtolower($gateway)] ?? throw new LarapayException("Unknown gateway: $gateway");

        return new PaymentGateway(new $driver($config));
    }
}
