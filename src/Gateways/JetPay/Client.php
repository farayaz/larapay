<?php

namespace Farayaz\Larapay\Gateways\JetPay;

use Farayaz\Larapay\Exceptions\LarapayException;
use Farayaz\Larapay\Exceptions\UnknownOutcomeException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final readonly class Client
{
    private const BASE_URL = 'https://jetpay.mybajet.ir/api/v1/credit-consumption/';

    public function __construct(private array $config) {}

    private function authenticate(): string
    {
        $cacheKey = $this->authTokenCacheKey();
        $cachedToken = Cache::get($cacheKey);

        if (is_string($cachedToken) && $cachedToken !== '') {
            return $cachedToken;
        }

        $result = $this->call('post', 'token', [
            'username' => $this->config['username'],
            'password' => $this->config['password'],
            'terminalId' => $this->config['terminal_id'],
        ], authenticated: false);
        $token = $result['token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new LarapayException('توکن احراز هویت دریافت نشد');
        }

        $tokenTtl = max(1, (int) ($result['expiresIn'] ?? 360) - 60);

        Cache::put($cacheKey, $token, $tokenTtl);

        return $token;
    }

    public function call(
        string $method,
        string $endpoint,
        array $data = [],
        int $timeout = 5,
        bool $authenticated = true,
        bool $retryOnUnauthorized = true
    ): array {
        $headers = $authenticated ? ['Authorization' => 'Bearer ' . $this->authenticate()] : [];

        try {
            $response = Http::timeout($timeout)
                ->asJson()->withoutRedirecting()
                ->acceptJson()
                ->withHeaders($headers)
                ->$method(self::BASE_URL . $endpoint, $data);

            if ($authenticated && $retryOnUnauthorized && $response->status() === 401) {
                Cache::forget($this->authTokenCacheKey());

                return $this->call(
                    $method,
                    $endpoint,
                    $data,
                    $timeout,
                    authenticated: true,
                    retryOnUnauthorized: false
                );
            }

            if ($response->redirect() || $response->serverError() || $response->status() === 408) {
                throw new UnknownOutcomeException('Unknown JetPay outcome.');
            }
            $response->throw();
            $payload = $response->json();

            if (! is_bool($payload['success'] ?? null)) {
                throw new UnknownOutcomeException('Malformed JetPay response.');
            }
            if (! $payload['success']) {
                $this->throwApiError($payload);
            }

            $result = $payload['result'] ?? [];
            if ($result === null) {
                return [];
            }

            if (! is_array($result)) {
                throw new UnknownOutcomeException('Malformed JetPay response.');
            }

            return $result;
        } catch (RequestException $exception) {
            $this->throwApiError($exception->response->json(), $exception->getMessage());
        } catch (ConnectionException $exception) {
            throw new UnknownOutcomeException(
                'جت‌پی: خطا ارتباطی با سرویس دهنده',
                LarapayException::CODE_CONNECTION_EXCEPTION
            );
        }
    }

    private function authTokenCacheKey(): string
    {
        return __CLASS__ . ':auth:' . sha1(implode('|', [
            $this->config['username'],
            $this->config['terminal_id'],
            hash('sha256', $this->config['password']),
            self::BASE_URL,
        ]));
    }

    private function throwApiError(mixed $response, ?string $fallback = null): never
    {
        $payload = is_array($response) ? $response : [];
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : [];
        $error = is_array($result['error'] ?? null) ? $result['error'] : [];
        $message = $error['fa'] ?? $error['en'] ?? $fallback ?? 'خطای نامشخص';

        $code = is_numeric($error['code'] ?? null) ? (int) $error['code'] : 0;

        throw new LarapayException('جت‌پی: ' . $message, $code);
    }
}
