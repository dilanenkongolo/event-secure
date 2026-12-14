<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Espaces à privilèges (organisateur, agent, admin) : la MFA doit être activée.
 * Le code « mfa_setup_required » permet au frontend d'envoyer vers l'écran d'activation.
 *
 * Une session d'un compte à MFA active n'a pu être ouverte que par POST /auth/mfa/verify
 * (ou en confirmant l'activation) : le second facteur est donc déjà prouvé.
 */
class EnsureMfaEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->requiresMfa() && ! $user->mfa_enabled) {
            return response()->json([
                'message' => 'Activez la double authentification pour accéder à cet espace.',
                'code' => 'mfa_setup_required',
            ], 403);
        }

        return $next($request);
    }
}
