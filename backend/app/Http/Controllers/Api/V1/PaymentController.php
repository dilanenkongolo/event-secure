<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentMethodResource;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    /** Délai minimal entre deux vérifications déclenchées par la page de retour. */
    private const REFRESH_INTERVAL_SECONDS = 10;

    public function __construct(private readonly PaymentService $payments) {}

    public function methods(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'currency' => ['required', Rule::enum(Currency::class)],
        ]);

        return PaymentMethodResource::collection(
            PaymentMethod::query()->usableFor(Currency::from($data['currency']))->get()
        );
    }

    /**
     * Lance un paiement. L'en-tête Idempotency-Key (généré par le navigateur à chaque
     * tentative) évite qu'un double clic ou une nouvelle soumission crée deux transactions.
     */
    public function store(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('pay', $order);

        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[A-Za-z0-9_-]{16,100}$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'En-tête Idempotency-Key manquant ou invalide (16 à 100 caractères alphanumériques).',
            ]);
        }

        $data = $request->validate([
            'method' => ['required', 'string', 'max:30'],
        ]);

        [$payment, $created] = $this->payments->initiate($order, strtoupper($data['method']), $key);

        return PaymentResource::make($payment)
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    /**
     * État d'une tentative. Un paiement en attente est revérifié auprès de l'agrégateur
     * (au plus toutes les 10 s) : la page de retour n'a jamais d'autre source de vérité.
     */
    public function show(Payment $payment): PaymentResource
    {
        Gate::authorize('view', $payment);

        $stale = $payment->last_checked_at === null
            || $payment->last_checked_at->lte(now()->subSeconds(self::REFRESH_INTERVAL_SECONDS));

        if ($payment->status === PaymentStatus::Pending && $stale) {
            $this->payments->refresh($payment);
            $payment->refresh();
        }

        return PaymentResource::make($payment);
    }
}
