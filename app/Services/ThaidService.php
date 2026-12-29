<?php

declare(strict_types=1);

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use RuntimeException;

/** Login with ThaID: OpenID Connect authorization code flow. Only the "pid" scope is requested. */
final class ThaidService
{
    public function __construct(private readonly ClientInterface $http = new Client(['timeout' => 15, 'connect_timeout' => 5, 'allow_redirects' => false]))
    {
    }

    /** Switched on and completely configured. */
    public static function ready(): bool
    {
        return config('thaid.enabled') && config('thaid.client_id') !== '' && config('thaid.client_secret') !== '' && self::canStorePid();
    }

    public static function canStorePid(): bool
    {
        return strlen((string) config('thaid.pid_key')) >= 32;
    }

    /** 13 digits with a correct check digit. */
    public static function validPid(string $pid): bool
    {
        if (preg_match('/^\d{13}$/', $pid) !== 1) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $pid[$i] * (13 - $i);
        }
        return (11 - $sum % 11) % 10 === (int) $pid[12];
    }

    /** Keyed hash: the national ID itself is never stored, and 13 digits are too few for a plain hash. */
    public static function hashPid(string $pid): string
    {
        if (!self::canStorePid()) {
            throw new RuntimeException('THAID_PID_KEY must have at least 32 characters');
        }
        return hash_hmac('sha256', $pid, (string) config('thaid.pid_key'));
    }

    public function authorizeUrl(string $state, string $nonce): string
    {
        return config('thaid.authorize_url') . '?' . http_build_query([
            'response_type' => 'code',
            'client_id'     => config('thaid.client_id'),
            'redirect_uri'  => config('thaid.redirect_uri'),
            'scope'         => 'openid pid',
            'state'         => $state,
            'nonce'         => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Exchange the code and return the verified national ID. Throws when anything does not check out. */
    public function pidFromCode(string $code, string $nonce): string
    {
        $token = $this->json('POST', (string) config('thaid.token_url'), [
            'auth'        => [config('thaid.client_id'), config('thaid.client_secret')],
            'form_params' => ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => config('thaid.redirect_uri')],
        ]);
        if (!is_string($token['id_token'] ?? null)) {
            throw new RuntimeException('ThaID: no id_token in the token response');
        }
        // Each key carries its own algorithm, so a token cannot choose a weaker one.
        $keys = JWK::parseKeySet($this->json('GET', (string) config('thaid.jwks_url')));
        JWT::$leeway = 60;
        $claims = (array) JWT::decode($token['id_token'], $keys);

        $client = (string) config('thaid.client_id');
        $audience = (array) ($claims['aud'] ?? []);
        $error = match (true) {
            ($claims['iss'] ?? null) !== config('thaid.issuer')           => 'wrong issuer',
            !in_array($client, $audience, true)                          => 'wrong audience',
            count($audience) > 1 && ($claims['azp'] ?? null) !== $client => 'wrong authorized party',
            !isset($claims['exp'])                                       => 'no expiry',
            !is_string($claims['nonce'] ?? null)                         => 'no nonce',
            !hash_equals($nonce, $claims['nonce'])                       => 'wrong nonce',
            default                                                      => null,
        };
        if ($error !== null) {
            throw new RuntimeException("ThaID: id_token refused, {$error}");
        }
        $pid = (string) ($claims['pid'] ?? $token['pid'] ?? '');
        if (!self::validPid($pid)) {
            throw new RuntimeException('ThaID: response has no valid pid');
        }
        return $pid;
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    private function json(string $method, string $url, array $options = []): array
    {
        $response = $this->http->request($method, $url, $options + ['http_errors' => false]);
        $data = json_decode((string) $response->getBody(), true);
        if ($response->getStatusCode() !== 200 || !is_array($data)) {
            // The body may hold personal data, so only the OAuth error code is reported.
            $code = is_array($data) && is_string($data['error'] ?? null) ? ' ' . preg_replace('/[^\w.-]/', '', substr($data['error'], 0, 60)) : '';
            throw new RuntimeException("ThaID: HTTP {$response->getStatusCode()} from " . parse_url($url, PHP_URL_PATH) . $code);
        }
        return $data;
    }
}
