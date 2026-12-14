<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Services\Auth\LoginSession;
use App\Services\Auth\MfaChallenge;
use App\Services\Auth\MfaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Double authentification TOTP (M1).
 *
 * Connexion : POST /auth/login répond { mfa_required: true } puis POST /auth/mfa/verify.
 * Enrôlement : POST /auth/mfa/setup (mot de passe) → QR Code, puis POST /auth/mfa/confirm (code).
 */
class MfaController extends Controller
{
    public function __construct(
        private readonly MfaService $mfa,
        private readonly MfaChallenge $challenge,
        private readonly LoginSession $sessions,
    ) {}

    /** Second facteur de la connexion : code TOTP ou code de récupération. */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:10'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:20'],
        ]);

        $pending = $this->challenge->pending($request);

        if ($pending === null) {
            return response()->json([
                'message' => 'La vérification a expiré. Reconnectez-vous avec votre mot de passe.',
                'code' => 'mfa_challenge_expired',
            ], 401);
        }

        $user = $pending['user'];
        $usedRecovery = ! empty($data['recovery_code']);

        $valid = $usedRecovery
            ? $this->mfa->useRecoveryCode($user, $data['recovery_code'])
            : $this->mfa->verifyTotp($user, (string) $data['code']);

        if (! $valid) {
            $locked = $this->challenge->fail($request);
            Log::warning('auth.mfa.failed', ['user' => $user->uuid, 'ip' => $request->ip(), 'locked' => $locked]);

            if ($locked) {
                return response()->json([
                    'message' => 'Trop de codes incorrects. Reconnectez-vous avec votre mot de passe.',
                    'code' => 'mfa_challenge_expired',
                ], 429);
            }

            throw ValidationException::withMessages([$usedRecovery ? 'recovery_code' : 'code' => 'Code incorrect ou déjà utilisé.']);
        }

        $this->challenge->clear($request);
        $this->sessions->open($request, $user, $pending['remember'], mfaVerified: true);

        if ($usedRecovery) {
            Log::notice('auth.mfa.recovery_code_used', ['user' => $user->uuid, 'remaining' => $this->mfa->remainingRecoveryCodes($user)]);
        }

        return UserResource::make($user->load('organizerProfile'))
            ->additional(['meta' => ['recovery_codes_remaining' => $this->mfa->remainingRecoveryCodes($user)]])
            ->response();
    }

    /** État de la MFA du compte connecté. */
    public function status(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'enabled' => $user->mfa_enabled,
            'required' => $user->requiresMfa(),
            'confirmed_at' => $user->mfa_confirmed_at?->toIso8601String(),
            'recovery_codes_remaining' => $user->mfa_enabled ? $this->mfa->remainingRecoveryCodes($user) : 0,
        ]]);
    }

    /** Début de l'enrôlement : nouveau secret et QR Code. Exige le mot de passe actuel. */
    public function setup(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password:web']]);

        /** @var User $user */
        $user = $request->user();

        if ($user->mfa_enabled) {
            throw ValidationException::withMessages(['mfa' => 'La double authentification est déjà active.']);
        }

        return response()->json(['data' => $this->mfa->beginSetup($user)]);
    }

    /** Fin de l'enrôlement : le premier code prouve que l'application est bien configurée. */
    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);

        /** @var User $user */
        $user = $request->user();
        $codes = $this->mfa->confirmSetup($user, $data['code']);

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'Code incorrect. Vérifiez l\'heure de votre téléphone et réessayez.']);
        }

        $request->session()->put(MfaChallenge::VERIFIED_AT, now()->getTimestamp());
        Log::notice('auth.mfa.enabled', ['user' => $user->uuid]);
        $user->notify(new SecurityAlert(SecurityAlert::MFA_ENABLED, occurredAt: now()->toIso8601String()));

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    /** Nouveaux codes de récupération (les anciens deviennent inutilisables). */
    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->requireCurrentCode($request, $user);

        Log::notice('auth.mfa.recovery_codes_regenerated', ['user' => $user->uuid]);
        $codes = $this->mfa->regenerateRecoveryCodes($user);
        $user->notify(new SecurityAlert(SecurityAlert::RECOVERY_CODES_REGENERATED, occurredAt: now()->toIso8601String()));

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    /** Désactivation : impossible pour les rôles où la MFA est obligatoire. */
    public function disable(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->requiresMfa()) {
            throw ValidationException::withMessages(['mfa' => 'La double authentification est obligatoire pour votre rôle.']);
        }

        $request->validate(['password' => ['required', 'string', 'current_password:web']]);
        $this->requireCurrentCode($request, $user);

        $this->mfa->disable($user);
        Log::notice('auth.mfa.disabled', ['user' => $user->uuid]);
        $user->notify(new SecurityAlert(SecurityAlert::MFA_DISABLED, occurredAt: now()->toIso8601String()));

        return response()->noContent();
    }

    private function requireCurrentCode(Request $request, User $user): void
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);

        if (! $user->mfa_enabled) {
            throw ValidationException::withMessages(['mfa' => 'La double authentification n\'est pas active.']);
        }

        if (! $this->mfa->verifyTotp($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou déjà utilisé.']);
        }

        $request->session()->put(MfaChallenge::VERIFIED_AT, now()->getTimestamp());
    }
}
