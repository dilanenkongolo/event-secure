<?php

namespace App\Http\Controllers\Api\V1\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanChargeResource;
use App\Models\PlanCharge;
use App\Models\PlanChargePayment;
use App\Services\Billing\PlanChargePaymentService;
use App\Services\Billing\PlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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

    /**
     * Paiement en ligne d'un frais (CinetPay). L'en-tête Idempotency-Key évite qu'un double clic
     * crée deux transactions. Le frais d'un autre organisateur répond 404.
     */
    public function pay(Request $request, PlanCharge $charge, PlanChargePaymentService $payments): JsonResponse
    {
        $this->ensureOwned($request, $charge);

        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[A-Za-z0-9_-]{16,100}$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'En-tête Idempotency-Key manquant ou invalide (16 à 100 caractères alphanumériques).',
            ]);
        }

        $data = $request->validate(['method' => ['required', 'string', 'max:30']]);

        [$payment, $created] = $payments->initiate($charge, $request->user(), strtoupper($data['method']), $key);

        return response()->json(['data' => $this->presentPayment($payment)], $created ? 201 : 200);
    }

    /** État d'un paiement de frais ; au retour de la page de paiement, revérifié auprès de l'agrégateur. */
    public function payment(Request $request, PlanChargePayment $chargePayment, PlanChargePaymentService $payments): JsonResponse
    {
        abort_unless($chargePayment->user_id === $request->user()->id, 404);

        if (! $chargePayment->status->isFinal()) {
            $payments->refresh($chargePayment);
            $chargePayment->refresh();
        }

        return response()->json(['data' => $this->presentPayment($chargePayment)]);
    }

    private function ensureOwned(Request $request, PlanCharge $charge): void
    {
        abort_unless($charge->organizer_id === $request->user()->organizerProfile?->id, 404);
    }

    /** @return array<string, mixed> */
    private function presentPayment(PlanChargePayment $payment): array
    {
        $charge = PlanCharge::query()->whereKey($payment->plan_charge_id)->firstOrFail();

        return [
            'uuid' => $payment->uuid,
            'status' => $payment->status->value,
            'payment_url' => $payment->status->isFinal() ? null : $payment->payment_url,
            'amount' => $payment->amount,
            'currency' => $payment->currency->value,
            'charge_amount' => $payment->charge_amount,
            'charge_currency' => $payment->charge_currency->value,
            'charge' => ['uuid' => $charge->uuid, 'kind' => $charge->kind, 'status' => $charge->status],
        ];
    }
}
