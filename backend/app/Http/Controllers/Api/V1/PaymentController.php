<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentMethodResource;
use App\Http\Resources\PaymentResource;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Payment\CurrencyConverter;
use App\Services\Payment\GatewayRegistry;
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

    /**
     * Moyens de paiement utilisables pour une commande dans cette devise. Si le montant est
     * fourni et qu'il sera converti, l'estimation du montant débité est donnée dans meta.
     */
    public function methods(Request $request, GatewayRegistry $gateways, CurrencyConverter $converter): AnonymousResourceCollection
    {
        $data = $request->validate([
            'currency' => ['required', Rule::enum(Currency::class)],
            'amount' => ['sometimes', 'integer', 'min:1', 'max:100000000000'],
            'event' => ['sometimes', 'uuid'],
        ]);

        // Formule Découverte : seuls les moyens Mobile Money sont proposés
        $mobileOnly = isset($data['event'])
            && (bool) Event::query()->where('uuid', $data['event'])->with('plan')->first()?->plan->mobile_money_only;

        $currency = Currency::from($data['currency']);
        $gateway = $gateways->default()->name();

        $methods = PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->each(fn (PaymentMethod $m) => $m->setAttribute('charge_currency', $converter->chargeCurrency($m, $currency, $gateway)?->value))
            ->filter(fn (PaymentMethod $m) => $m->getAttribute('charge_currency') !== null)
            ->filter(fn (PaymentMethod $m) => ! $mobileOnly || $m->channel === PaymentMethod::CHANNEL_MOBILE_MONEY)
            ->values();

        $converted = $methods->first(fn (PaymentMethod $m) => $m->getAttribute('charge_currency') !== $currency->value);
        $meta = ['conversion' => null];

        if ($converted !== null) {
            $to = Currency::from($converted->getAttribute('charge_currency'));
            $rate = $converter->current($currency, $to);
            $meta['conversion'] = [
                'from' => $currency->value,
                'to' => $to->value,
                'rate' => $rate?->display(),
                'effective_at' => $rate?->effective_at->toIso8601String(),
                // Estimation : le montant exact est figé au lancement du paiement
                'amount' => isset($data['amount']) && $rate !== null ? $converter->convert((int) $data['amount'], $rate->rate_scaled, $to) : null,
            ];
        }

        return PaymentMethodResource::collection($methods)->additional(['meta' => $meta]);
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
