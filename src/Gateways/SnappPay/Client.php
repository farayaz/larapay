<?php

namespace Farayaz\Larapay\Gateways\SnappPay;

use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Exceptions\UnknownOutcomeException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final readonly class Client
{
    private const SANDBOX_API = 'https://api.snapppay.dev';

    private string $base;

    private bool $sandbox;

    public function __construct(private array $config)
    {
        $baseUrl = isset($config['base_url']) ? rtrim($config['base_url'], '/') : null;
        $this->sandbox = (bool) ($config['sandbox'] ?? ($baseUrl === self::SANDBOX_API));
        $this->base = $baseUrl ?? ($this->sandbox ? self::SANDBOX_API : 'https://api.snapppay.ir');
        if (! str_starts_with($this->base, 'https://') || ! filter_var($this->base, FILTER_VALIDATE_URL)) {
            throw new LarapayException('Invalid SnappPay base URL.');
        }
    }

    public function paymentUrl(string $token): string
    {
        if (trim($token) === '') {
            throw new LarapayException('Missing SnappPay payment token.');
        }

        $host = $this->sandbox ? 'payment.snapppay.dev' : 'payment.snapppay.ir';

        return 'https://' . $host . '/?paymentToken=' . rawurlencode($token);
    }

    private function authenticate(): string
    {
        $key = 'larapay:snapp:' . hash('sha256', serialize([$this->base, $this->config['client_id'], $this->config['username'], $this->config['client_secret'], $this->config['password']]));
        $token = Cache::get($key);
        if (is_string($token) && $token !== '') {
            return $token;
        }
        try {
            $response = Http::asForm()->withoutRedirecting()->timeout(10)->withBasicAuth($this->config['client_id'], $this->config['client_secret'])->post($this->base . '/api/online/v1/oauth/token', [
                'username' => $this->config['username'], 'password' => $this->config['password'], 'grant_type' => 'password', 'scope' => 'online-merchant',
            ]);
        } catch (ConnectionException $e) {
            throw new LarapayException('SnappPay authentication unavailable.', 0, $e);
        }
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new LarapayException('SnappPay authentication failed.');
        }
        $ttl = (int) $response->json('expires_in') - 10;
        if ($ttl > 0) {
            Cache::put($key, $token, $ttl);
        }

        return $token;
    }

    public function call(string $action, array $payload): array
    {
        $url = $this->base . ($action === 'eligible' ? '/api/online/offer/v1/' : '/api/online/payment/v1/') . $action;
        $http = Http::asJson()->acceptJson()->withoutRedirecting()->timeout(30)->withToken($this->authenticate());
        try {
            $response = in_array($action, ['eligible', 'status'], true) ? $http->get($url, $payload) : $http->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new UnknownOutcomeException("SnappPay $action timed out.", LarapayException::CODE_CONNECTION_EXCEPTION, $e);
        }
        $body = $response->json();
        if ($response->redirect() || $response->serverError() || $response->status() === 408 || ($response->successful() && (! is_bool($body['successful'] ?? null) || ($body['successful'] && ! is_array($body['response'] ?? null))))) {
            throw new UnknownOutcomeException("Unknown SnappPay $action outcome.");
        }
        if (! $response->successful() || ! $body['successful']) {
            $error = $body['errorData'] ?? [];
            throw new LarapayException((string) ($error['message'] ?? "SnappPay $action rejected."), (int) ($error['errorCode'] ?? $error['code'] ?? $response->status()));
        }

        return $body['response'];
    }
}
