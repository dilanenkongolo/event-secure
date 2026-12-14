<?php

use App\Enums\Role;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Organizer\EventController as OrganizerEventController;
use App\Http\Controllers\Api\V1\Organizer\TicketTypeController;
use App\Http\Controllers\Api\V1\Public\EventController as PublicEventController;
use App\Http\Controllers\Api\V1\Public\ReferenceController;
use Illuminate\Support\Facades\Route;

/*
| API REST /api/v1 (préfixe défini dans bootstrap/app.php).
| Authentification SPA par cookie Sanctum : appeler GET /sanctum/csrf-cookie avant tout POST.
*/

// ---------- Authentification (M1) ----------
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

// ---------- Catalogue public (M3, M4) ----------
Route::middleware('throttle:api')->group(function () {
    Route::get('events', [PublicEventController::class, 'index']);
    Route::get('events/{event}', [PublicEventController::class, 'show']);
    Route::get('events/{event}/ticket-types', [PublicEventController::class, 'ticketTypes']);
    Route::get('venues', [ReferenceController::class, 'venues']);
    Route::get('event-categories', [ReferenceController::class, 'categories']);
});

// ---------- Espace organisateur (M3, M4) ----------
// La MFA obligatoire sera ajoutée à ce groupe avec le module MFA.
Route::prefix('organizer')
    ->middleware(['auth:sanctum', 'active', 'role:'.Role::Organizer->value, 'throttle:api'])
    ->group(function () {
        Route::apiResource('events', OrganizerEventController::class);
        Route::post('events/{event}/publish', [OrganizerEventController::class, 'publish']);
        Route::post('events/{event}/cancel', [OrganizerEventController::class, 'cancel']);

        Route::apiResource('events.ticket-types', TicketTypeController::class)
            ->except('show')
            ->parameters(['ticket-types' => 'ticketType'])
            ->scoped();
    });
