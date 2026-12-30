<?php

namespace App\Services\Contisign;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/*
|--------------------------------------------------------------------------
| ContisignAuthService  (reused from the Sistemas Contino integration)
|--------------------------------------------------------------------------
| Owns the ContiSign bearer token: sign in, cache with expiry, refresh early.
| Callers just ask for token(). Token validity uses the API's `expiresIn`
| when present, else config('contisign.token.fallback_ttl'); refreshes within
| `refresh_skew` seconds of expiry.
*/
class ContisignAuthService
{
    private string $base;
    private array $cfg;

    public function __construct()
    {
        $this->base = rtrim((string) config('contisign.base_url'), '/');
        $this->cfg  = config('contisign');
    }

    public function token(): string
    {
        $cached = Cache::get($this->cacheKey());

        if ($cached && isset($cached['token'], $cached['expires_at'])) {
            if (! $this->isNearExpiry($cached['expires_at'])) {
                return $cached['token'];
            }
            try {
                return $this->refresh($cached['token']);
            } catch (\Throwable $e) {
                Log::warning('ContiSign token refresh failed, re-authenticating.', ['error' => $e->getMessage()]);
            }
        }

        return $this->signIn();
    }

    public function signIn(): string
    {
        $response = $this->client()->post($this->base . $this->cfg['endpoints']['signin'], [
            'email'    => $this->cfg['credentials']['email'],
            'password' => $this->cfg['credentials']['password'],
        ]);

        if (! $response->successful()) {
            Log::error('ContiSign sign-in failed.', ['status' => $response->status(), 'body' => $response->body()]);
            throw new RuntimeException('ContiSign authentication failed.');
        }

        return $this->storeFromResponse($response->json());
    }

    public function refresh(string $currentToken): string
    {
        $response = $this->client()
            ->withHeaders(['Authorization' => $currentToken])
            ->post($this->base . $this->cfg['endpoints']['refresh']);

        if (! $response->successful()) {
            throw new RuntimeException('ContiSign token refresh failed.');
        }

        return $this->storeFromResponse($response->json());
    }

    public function forget(): void
    {
        Cache::forget($this->cacheKey());
    }

    /* ---------------- internals ---------------- */

    private function storeFromResponse(array $data): string
    {
        $token = $data['token'] ?? null;
        if (! $token) {
            throw new RuntimeException('ContiSign response did not include a token.');
        }

        $expiresAt = $this->resolveExpiry($data['expiresIn'] ?? null);
        Cache::put($this->cacheKey(), ['token' => $token, 'expires_at' => $expiresAt], $expiresAt);

        return $token;
    }

    private function resolveExpiry(mixed $expiresIn): int
    {
        if (is_string($expiresIn) && $expiresIn !== '') {
            return strtotime($expiresIn) ?: $this->fallbackExpiry();
        }
        return $this->fallbackExpiry();
    }

    private function fallbackExpiry(): int
    {
        return time() + (int) $this->cfg['token']['fallback_ttl'];
    }

    private function isNearExpiry(int $expiresAt): bool
    {
        return time() >= ($expiresAt - (int) $this->cfg['token']['refresh_skew']);
    }

    private function cacheKey(): string
    {
        return (string) $this->cfg['token']['cache_key'];
    }

    private function client()
    {
        return Http::timeout((int) $this->cfg['http']['timeout'])
            ->connectTimeout((int) $this->cfg['http']['connect_timeout'])
            ->acceptJson();
    }
}
