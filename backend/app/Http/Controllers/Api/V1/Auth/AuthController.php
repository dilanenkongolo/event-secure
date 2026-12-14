<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\LoginThrottle;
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
    public function __construct(private readonly LoginThrottle $throttle) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::create($request->safe()->only(['name', 'email', 'phone', 'password']));
            $user->assignRole(Role::Client->value);

            return $user;
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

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

        $credentials = $request->only(['email', 'password']);

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            $this->throttle->hit($request);

            // Message générique : on ne révèle pas si le compte existe
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            $this->throttle->hit($request);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $this->throttle->clear($request);

        // Nouvel identifiant de session : protège contre la fixation de session
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return UserResource::make($user->load('organizerProfile'))->response();
    }

    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user()->load('organizerProfile'));
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
