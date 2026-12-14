<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ouverture de la session authentifiée (cookie Sanctum, garde « web »).
 * Point de passage unique : après inscription, après le mot de passe seul (MFA inactive)
 * ou après le second facteur.
 */
class LoginSession
{
    public function __construct(private readonly DeviceRecognizer $devices) {}

    public function open(Request $request, User $user, bool $remember, bool $mfaVerified = false): void
    {
        Auth::guard('web')->login($user, $remember);

        // Nouvel identifiant de session : protège contre la fixation de session
        $request->session()->regenerate();

        if ($mfaVerified) {
            $request->session()->put(MfaChallenge::VERIFIED_AT, now()->getTimestamp());
        }

        $user->forceFill(['last_login_at' => now()])->save();

        // Appareil inconnu : alerte de sécurité (sauf premier appareil du compte)
        $this->devices->remember($user, $request);
    }
}
