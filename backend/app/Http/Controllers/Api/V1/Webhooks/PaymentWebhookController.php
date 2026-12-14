<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payment\GatewayRegistry;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Notifications serveur à serveur des agrégateurs (POST /webhooks/{gateway}).
 * Pas de session ni de CSRF : l'authenticité vient de la signature, et la décision
 * d'une vérification directe auprès de l'agrégateur.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly PaymentService $payments,
    ) {}

    public function __invoke(Request $request, string $gateway): JsonResponse
    {
        abort_unless($this->gateways->has($gateway), 404);

        // CinetPay teste la disponibilité de l'URL par un GET
        if ($request->isMethod('GET')) {
            return response()->json(['status' => 'ok']);
        }

        $result = $this->payments->handleNotification($gateway, $request);

        if ($result === 'invalid_signature') {
            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        return response()->json(['status' => 'received']);
    }
}
