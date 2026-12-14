<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Services\Auth\DeviceRecognizer;
use App\Services\Auth\LoginSession;
use App\Services\Auth\LoginThrottle;
use App\Services\Auth\MfaChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Authentification SPA par cookie de session (Sanctum, garde « web »).
 * Aucun jeton n'est renvoyé au navigateur : un XSS ne peut pas le voler.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly LoginThrottle $throttle,
        private readonly MfaChallenge $challenge,
        private readonly LoginSession $sessions,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::create($request->safe()->only(['name', 'email', 'phone', 'password']));
            $user->assignRole(Role::Client->value);

            return $user;
        });

        $this->sessions->open($request, $user, false);

        return UserResource::make($user->load('organizerProfile'))
            ->response()
            ->setStatusCode(201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        if ($this->throttle->tooManyAttempts($request)) {
            Log::channel('stack')->warning('auth.login.locked', ['ip' => $request->ip()]);

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => $this->throttle->availableIn($request)]),
            ])->status(429);
        }

        $guard = Auth::guard('web');

        // validate() vérifie le mot de passe sans ouvrir de session
        if (! $guard->validate($request->only(['email', 'password']))) {
            $this->throttle->hit($request);

            // Message générique : on ne révèle pas si le compte existe
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        if (! $user->isActive()) {
            $this->throttle->hit($request);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $this->throttle->clear($request);

        if ($user->mfa_enabled) {
            // Mot de passe correct, mais la session ne s'ouvre qu'après le second facteur
            $this->challenge->start($request, $user, $request->boolean('remember'));

            return response()->json(['mfa_required' => true]);
        }

        $this->sessions->open($request, $user, $request->boolean('remember'));

        return UserResource::make($user->load('organizerProfile'))->response();
    }

    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user()->load('organizerProfile'));
    }

    /**
     * Changement de mot de passe. Les autres sessions sont fermées par le middleware
     * AuthenticateSession de Sanctum (l'empreinte du mot de passe ne correspond plus).
     */
    public function changePassword(ChangePasswordRequest $request, DeviceRecognizer $devices): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['password' => $request->validated('password'), 'remember_token' => null])->save();

        $request->session()->regenerate();
        Log::notice('auth.password.changed', ['user' => $user->uuid]);

        $user->notify(new SecurityAlert(SecurityAlert::PASSWORD_CHANGED, [
            'device' => $devices->device($request->userAgent()),
        ], now()->toIso8601String()));

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
