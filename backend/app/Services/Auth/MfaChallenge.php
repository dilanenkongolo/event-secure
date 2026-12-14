<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Connexion « en attente du second facteur », gardée dans la session (non authentifiée).
 *
 * Le mot de passe a été vérifié, mais aucun accès n'est ouvert : seul POST /auth/mfa/verify
 * peut transformer cet état en session authentifiée. L'état expire après 5 minutes et
 * après 5 codes faux (il faut alors ressaisir le mot de passe).
 */
class MfaChallenge
{
    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 5;

    /** Horodatage du dernier second facteur réussi (re-confirmation des actions sensibles). */
    public const VERIFIED_AT = 'mfa.verified_at';

    private const KEY = 'mfa.pending';

    public function start(Request $request, User $user, bool $remember): void
    {
        // Nouvel identifiant de session avant de mémoriser l'état intermédiaire
        $request->session()->regenerate();

        $request->session()->put(self::KEY, [
            'user_id' => $user->id,
            'remember' => $remember,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp(),
            'attempts' => 0,
        ]);
    }

    /**
     * Utilisateur en attente, ou null si aucune connexion en attente valide.
     *
     * @return array{user: User, remember: bool}|null
     */
    public function pending(Request $request): ?array
    {
        $state = $request->session()->get(self::KEY);

        if (! is_array($state) || ($state['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->clear($request);

            return null;
        }

        $user = User::find($state['user_id']);

        if (! $user || ! $user->isActive() || ! $user->mfa_enabled) {
            $this->clear($request);

            return null;
        }

        return ['user' => $user, 'remember' => (bool) $state['remember']];
    }

    /** Enregistre un code faux ; renvoie true si la limite est atteinte (l'attente est alors annulée). */
    public function fail(Request $request): bool
    {
        $state = $request->session()->get(self::KEY);
        $state['attempts'] = ($state['attempts'] ?? 0) + 1;

        if ($state['attempts'] >= self::MAX_ATTEMPTS) {
            $this->clear($request);

            return true;
        }

        $request->session()->put(self::KEY, $state);

        return false;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
