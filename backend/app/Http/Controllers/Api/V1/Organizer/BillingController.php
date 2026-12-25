<?php

namespace App\Http\Controllers\Api\V1\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanChargeResource;
use App\Models\PlanCharge;
use App\Services\Billing\PlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Formule de l'organisateur connecté : abonnement en cours, frais à payer et historique.
 */
class BillingController extends Controller
{
    public function __construct(private readonly PlanService $plans) {}

    public function show(Request $request): JsonResponse
    {
        $organizer = $request->user()->organizerProfile;
        abort_if($organizer === null, 404);

        $subscription = $organizer->activeSubscription();
        $charges = $organizer->planCharges()
            ->with(['plan', 'event'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => [
            'subscription' => $subscription === null ? null : [
                'period_starts_at' => $subscription->period_starts_at->toIso8601String(),
                // Fin du dernier mois payé (mois déjà réglés à l'avance compris)
                'active_until' => $charges
                    ->where('kind', PlanCharge::KIND_MONTHLY)
                    ->where('status', PlanCharge::PAID)
                    ->max('period_ends_at')
                    ?->toIso8601String(),
            ],
            'charges' => PlanChargeResource::collection($charges),
        ]]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $organizer = $request->user()->organizerProfile;
        abort_if($organizer === null, 404);

        $charge = $this->plans->requestSubscription($organizer);

        return PlanChargeResource::make($charge->load('plan'))
            ->response()
            ->setStatusCode($charge->wasRecentlyCreated ? 201 : 200);
    }
}
