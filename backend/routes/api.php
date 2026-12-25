<?php

use App\Enums\Role;
use App\Http\Controllers\Api\V1\Admin\ExchangeRateController;
use App\Http\Controllers\Api\V1\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\PlanChargeController as AdminPlanChargeController;
use App\Http\Controllers\Api\V1\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\StatsController as AdminStatsController;
use App\Http\Controllers\Api\V1\Admin\TicketController as AdminTicketController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\MfaController;
use App\Http\Controllers\Api\V1\ContactRequestController;
use App\Http\Controllers\Api\V1\Controller\AccessController;
use App\Http\Controllers\Api\V1\Dev\FakeGatewayController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\Organizer\BillingController;
use App\Http\Controllers\Api\V1\Organizer\ControllerAssignmentController;
use App\Http\Controllers\Api\V1\Organizer\EventController as OrganizerEventController;
use App\Http\Controllers\Api\V1\Organizer\EventStatsController;
use App\Http\Controllers\Api\V1\Organizer\TicketTypeController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\Public\EventController as PublicEventController;
use App\Http\Controllers\Api\V1\Public\PlanController;
use App\Http\Controllers\Api\V1\Public\ReferenceController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\Api\V1\Webhooks\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
| API REST /api/v1 (préfixe défini dans bootstrap/app.php).
| Authentification SPA par cookie Sanctum : appeler GET /sanctum/csrf-cookie avant tout POST.
*/

// ---------- Authentification (M1) ----------
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Second facteur d'une connexion en attente (session non encore authentifiée)
    Route::post('mfa/verify', [MfaController::class, 'verify'])->middleware('throttle:mfa');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::put('password', [AuthController::class, 'changePassword'])->middleware('throttle:login');

        Route::prefix('mfa')->middleware('throttle:mfa')->group(function () {
            Route::get('/', [MfaController::class, 'status']);
            Route::post('setup', [MfaController::class, 'setup']);
            Route::post('confirm', [MfaController::class, 'confirm']);
            Route::post('recovery-codes', [MfaController::class, 'regenerateRecoveryCodes']);
            Route::delete('/', [MfaController::class, 'disable']);
        });
    });
});

// Coordonnées publiques de l'équipe commerciale (WhatsApp)
Route::get('contact/info', [ContactRequestController::class, 'info'])->middleware('throttle:api');

// ---------- Catalogue public (M3, M4) ----------
Route::middleware('throttle:api')->group(function () {
    Route::get('events', [PublicEventController::class, 'index']);
    Route::get('events/{event}', [PublicEventController::class, 'show']);
    Route::get('events/{event}/ticket-types', [PublicEventController::class, 'ticketTypes']);
    Route::get('venues', [ReferenceController::class, 'venues']);
    Route::get('event-categories', [ReferenceController::class, 'categories']);
    Route::get('payment-methods', [PaymentController::class, 'methods']);
    Route::get('plans', [PlanController::class, 'index']);
});

// ---------- Commandes et paiements (M5, M6) ----------
// Chaque commande et chaque paiement n'est visible que de son acheteur (policies, 404 sinon).
Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:orders');
    Route::get('orders/{order}', [OrderController::class, 'show']);
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::post('orders/{order}/payments', [PaymentController::class, 'store'])->middleware('throttle:payments');
    Route::get('payments/{payment}', [PaymentController::class, 'show']);

    // Billets (M7) : le jeton n'est jamais renvoyé en JSON, seulement sous forme de QR ou de PDF
    Route::get('tickets', [TicketController::class, 'index']);
    Route::get('tickets/{ticket}', [TicketController::class, 'show']);
    Route::get('tickets/{ticket}/qr', [TicketController::class, 'qr']);
    Route::get('tickets/{ticket}/download', [TicketController::class, 'download']);

    // Notifications in-app (M9)
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{id}/read', [NotificationController::class, 'read']);

    // Contrat sur mesure et demandes spéciales (organisateurs)
    Route::post('contact-requests', [ContactRequestController::class, 'store'])->middleware('throttle:contact');

    // Simulateur de la passerelle factice : répond 404 en production
    Route::get('dev/fake-gateway/{transaction}', [FakeGatewayController::class, 'show']);
    Route::post('dev/fake-gateway/{transaction}', [FakeGatewayController::class, 'complete']);
});

// PDF d'un billet : l'URL signée et temporaire (GET /tickets/{uuid}/download) vaut autorisation
Route::get('tickets/{ticket}/pdf', [TicketController::class, 'pdf'])
    ->name('tickets.pdf')
    ->middleware(['signed:relative', 'throttle:api']);

// Notifications serveur à serveur des agrégateurs (sans session ni CSRF)
Route::match(['get', 'post'], 'webhooks/{gateway}', PaymentWebhookController::class)
    ->whereIn('gateway', ['cinetpay', 'fake'])
    ->middleware('throttle:webhooks');

// ---------- Espace organisateur (M3, M4) ----------
// MFA obligatoire (middleware « mfa ») pour tous les espaces à privilèges.
Route::prefix('organizer')
    ->middleware(['auth:sanctum', 'active', 'role:'.Role::Organizer->value, 'mfa', 'throttle:api'])
    ->group(function () {
        Route::apiResource('events', OrganizerEventController::class);

        // Formule : abonnement, frais Premium à payer (M12)
        Route::get('billing', [BillingController::class, 'show']);
        Route::post('billing/subscription', [BillingController::class, 'subscribe']);
        Route::post('billing/charges/{charge}/payments', [BillingController::class, 'pay'])->middleware('throttle:payments');
        Route::get('billing/payments/{chargePayment}', [BillingController::class, 'payment']);
        Route::post('events/{event}/publish', [OrganizerEventController::class, 'publish']);
        Route::post('events/{event}/cancel', [OrganizerEventController::class, 'cancel']);

        // Agents de contrôle affectés à l'événement, et suivi des entrées (M8)
        Route::get('events/{event}/controllers', [ControllerAssignmentController::class, 'index']);
        Route::post('events/{event}/controllers', [ControllerAssignmentController::class, 'store']);
        Route::delete('events/{event}/controllers/{agent}', [ControllerAssignmentController::class, 'destroy']);

        // Reporting (M10)
        Route::get('events/{event}/stats', [EventStatsController::class, 'show']);
        Route::get('events/{event}/export.csv', [EventStatsController::class, 'export'])->middleware('throttle:exports');

        Route::apiResource('events.ticket-types', TicketTypeController::class)
            ->except('show')
            ->parameters(['ticket-types' => 'ticketType'])
            ->scoped();
    });

// ---------- Contrôle d'accès (M8) ----------
// Agents de contrôle uniquement, MFA obligatoire ; le scan est limité par agent.
Route::prefix('controller')
    ->middleware(['auth:sanctum', 'active', 'role:'.Role::Controller->value, 'mfa', 'throttle:api'])
    ->group(function () {
        Route::get('events', [AccessController::class, 'events']);
        Route::post('events/{event}/scan', [AccessController::class, 'scan'])->middleware('throttle:scan');
        Route::get('scans', [AccessController::class, 'history']);
    });

// ---------- Administration ----------
Route::prefix('admin')
    ->middleware(['auth:sanctum', 'active', 'role:'.Role::Admin->value, 'mfa', 'throttle:api'])
    ->group(function () {
        Route::post('payments/{payment}/refund', [AdminPaymentController::class, 'refund']);
        Route::post('tickets/{ticket}/reissue', [AdminTicketController::class, 'reissue']);

        // Formules et frais des organisateurs (M12)
        Route::get('plans', [AdminPlanController::class, 'index']);
        Route::patch('plans/{plan}', [AdminPlanController::class, 'update']);
        Route::get('plan-charges', [AdminPlanChargeController::class, 'index']);
        Route::post('plan-charges/{charge}/mark-paid', [AdminPlanChargeController::class, 'markPaid']);
        Route::post('plan-charges/{charge}/cancel', [AdminPlanChargeController::class, 'cancel']);

        // Taux de change USD → CDF des paiements convertis
        Route::get('exchange-rates', [ExchangeRateController::class, 'index']);
        Route::post('exchange-rates', [ExchangeRateController::class, 'store']);

        // Reporting (M10)
        Route::get('stats', [AdminStatsController::class, 'show']);
        Route::get('stats/export.csv', [AdminStatsController::class, 'export'])->middleware('throttle:exports');
    });
