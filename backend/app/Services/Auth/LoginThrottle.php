<?php

namespace App\Services\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * 5 échecs en 15 minutes bloquent temporairement le couple e-mail + IP (M1, OWASP A07).
 * Seuls les échecs comptent : une connexion réussie remet le compteur à zéro.
 */
class LoginThrottle
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 15 * 60;

    public function tooManyAttempts(Request $request): bool
    {
        return RateLimiter::tooManyAttempts($this->key($request), self::MAX_ATTEMPTS);
    }

    public function availableIn(Request $request): int
    {
        return RateLimiter::availableIn($this->key($request));
    }

    public function hit(Request $request): void
    {
        RateLimiter::hit($this->key($request), self::DECAY_SECONDS);
    }

    public function clear(Request $request): void
    {
        RateLimiter::clear($this->key($request));
    }

    private function key(Request $request): string
    {
        // Empreinte : l'adresse e-mail n'apparaît pas en clair dans Redis
        return 'login:'.hash('sha256', Str::lower((string) $request->input('email')).'|'.$request->ip());
    }
}
