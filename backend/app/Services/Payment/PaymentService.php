<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Events\PaymentSucceeded;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Notifications\PaymentRefunded;
use App\Services\Billing\PlanChargePaymentService;
use App\Services\Billing\PlanService;
use App\Services\Order\OrderService;
use App\Services\Payment\Data\CheckoutRequest;
use App\Services\Payment\Data\GatewayStatus;
use App\Services\Payment\Exceptions\GatewayException;
use App\Services\Ticket\TicketIssuer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Paiements (M6). Règle centrale : une commande n'est payée qu'après une réponse
 * serveur à serveur de l'agrégateur (fetchStatus). Ni le retour du navigateur ni
 * le contenu d'une notification ne suffisent.
 */
class PaymentService
{
    /** En-têtes conservés dans le journal des notifications (jamais de cookie). */
    private const LOGGED_HEADERS = ['content-type', 'user-agent', 'x-token', 'x-fake-signature'];

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly OrderService $orders,
        private readonly TicketIssuer $tickets,
        private readonly CurrencyConverter $converter,
        private readonly PlanService $plans,
        private readonly PlanChargePaymentService $chargePayments,
    ) {}

    /**
     * Lance une tentative de paiement. Idempotent : la même clé renvoie la même tentative.
     *
     * @return array{0: Payment, 1: bool} le paiement, et true s'il vient d'être créé
     */
    public function initiate(Order $order, string $methodCode, string $idempotencyKey): array
    {
        if ($existing = $this->findByIdempotencyKey($order, $methodCode, $idempotencyKey)) {
            return [$existing, false];
        }

        $gateway = $this->gateways->default();

        // Devise débitée : celle de la commande si l'agrégateur l'encaisse, sinon conversion (USD → CDF)
        $method = PaymentMethod::query()->where('code', $methodCode)->first();
        $chargeCurrency = $method === null ? null : $this->converter->chargeCurrency($method, $order->currency, $gateway->name());
        if ($chargeCurrency === null) {
            throw ValidationException::withMessages([
                'method' => 'Ce moyen de paiement n’est pas disponible pour une commande en '.$order->currency->value.'.',
            ]);
        }

        // Formule Découverte : Mobile Money uniquement
        if (! $this->plans->allowsChannel($order->event, $method->channel)) {
            throw ValidationException::withMessages(['method' => 'Cet événement n’accepte que le paiement par Mobile Money.']);
        }

        try {
            $payment = DB::transaction(function () use ($order, $method, $idempotencyKey, $gateway, $chargeCurrency) {
                $order = $this->orders->lock($order);

                if (! $order->isPayable()) {
                    throw new ConflictHttpException('Cette commande n’est plus payable : elle a expiré, été annulée ou déjà été payée.');
                }

                // Montant figé à l'initialisation : c'est lui que l'agrégateur doit confirmer
                $charge = $this->converter->quote($order->total_amount, $order->currency, $chargeCurrency);

                $payment = new Payment;
                $payment->forceFill([
                    'order_id' => $order->id,
                    'gateway' => $gateway->name(),
                    'method_code' => $method->code,
                    // Identifiant unique côté agrégateur : alphanumérique, non devinable
                    'transaction_id' => 'EVS'.Str::upper((string) Str::ulid()),
                    'idempotency_key' => $idempotencyKey,
                    'amount' => $charge->amount,
                    'currency' => $charge->currency,
                    'order_amount' => $order->total_amount,
                    'order_currency' => $order->currency,
                    'exchange_rate_id' => $charge->rate?->id,
                    'exchange_rate_scaled' => $charge->rate?->rate_scaled,
                    'status' => PaymentStatus::Initiated,
                ])->save();

                if ($charge->rate !== null) {
                    Log::info('payment.converted', [
                        'payment' => $payment->uuid,
                        'order' => "{$order->total_amount} {$order->currency->value}",
                        'charged' => "{$charge->amount} {$charge->currency->value}",
                        'rate' => $charge->rate->display(),
                    ]);
                }

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // Deux requêtes simultanées avec la même clé : la seconde renvoie la tentative de la première
            return [$this->findByIdempotencyKey($order, $methodCode, $idempotencyKey)
                ?? throw new ConflictHttpException('Tentative de paiement en cours, réessayez.'), false];
        }

        // Appel réseau hors transaction : aucun verrou n'est tenu pendant l'attente de l'agrégateur
        $buyer = $order->user;
        try {
            $initiated = $gateway->initiate(new CheckoutRequest(
                transactionId: $payment->transaction_id,
                amount: $payment->amount,
                currency: $payment->currency,
                description: 'Commande '.$order->reference,
                returnUrl: str_replace('{order}', $order->uuid, (string) config('payments.return_url')),
                channel: $method->channel,
                reference: $order->reference,
                customerId: $buyer->uuid,
                customerName: $buyer->name,
                customerEmail: $buyer->email,
                customerPhone: $buyer->phone,
            ));
        } catch (GatewayException $e) {
            Log::error('Initialisation de paiement échouée', ['payment' => $payment->uuid, 'error' => $e->getMessage()]);
            $payment->forceFill(['status' => PaymentStatus::Failed, 'gateway_status' => 'INIT_ERROR'])->save();

            throw new HttpException(502, 'Le service de paiement est momentanément indisponible. Réessayez dans quelques instants.');
        }

        $payment->forceFill([
            'status' => PaymentStatus::Pending,
            'payment_url' => $initiated->paymentUrl,
        ])->save();

        return [$payment, true];
    }

    /**
     * Traite une notification entrante : journalisation brute, authentification,
     * puis vérification serveur à serveur. Renvoie le résultat du traitement.
     */
    public function handleNotification(string $gatewayName, Request $request): string
    {
        $gateway = $this->gateways->get($gatewayName);
        $verified = $gateway->verifyNotification($request);

        $event = new PaymentEvent;
        $event->forceFill([
            'gateway' => $gatewayName,
            'headers' => collect(self::LOGGED_HEADERS)
                ->mapWithKeys(fn (string $h) => [$h => $request->header($h)])
                ->filter()
                ->all(),
            'payload' => $this->redact($request->all()),
            'signature_valid' => $verified->signatureValid,
            'ip' => $request->ip(),
            'received_at' => now(),
        ])->save();

        $payment = $verified->transactionId === null ? null : Payment::query()
            ->where('gateway', $gatewayName)
            ->where('transaction_id', $verified->transactionId)
            ->first();

        // Pas une commande : peut-être un frais de formule (transaction EVF…)
        $chargePayment = $payment === null && $verified->transactionId !== null
            ? $this->chargePayments->findByTransaction($gatewayName, $verified->transactionId)
            : null;

        $result = match (true) {
            ! $verified->signatureValid => 'invalid_signature',
            $payment !== null => $this->refresh($payment),
            $chargePayment !== null => $this->chargePayments->refresh($chargePayment),
            default => 'unknown_transaction',
        };

        $event->forceFill([
            'payment_id' => $payment?->id,
            'plan_charge_payment_id' => $chargePayment?->id,
            'processed_at' => now(),
            'processing_result' => $result,
        ])->save();

        if ($result === 'invalid_signature') {
            Log::warning('Notification de paiement à signature invalide', ['gateway' => $gatewayName, 'event' => $event->id, 'ip' => $request->ip()]);
        }

        return $result;
    }

    /** Interroge l'agrégateur et applique l'état obtenu. */
    public function refresh(Payment $payment): string
    {
        if ($payment->status->isFinal()) {
            return 'already_final';
        }

        try {
            $status = $this->gateways->get($payment->gateway)->fetchStatus($payment->transaction_id);
        } catch (GatewayException $e) {
            Log::warning('Vérification de paiement impossible', ['payment' => $payment->uuid, 'error' => $e->getMessage()]);
            $payment->forceFill(['last_checked_at' => now()])->save();

            return 'check_failed';
        }

        return $this->apply($payment, $status);
    }

    /**
     * Revérifie les paiements restés sans réponse (notification perdue) ;
     * ceux trop anciens sont abandonnés.
     */
    public function pollPending(): int
    {
        $checked = 0;
        $abandonBefore = now()->subHours((int) config('payments.polling.abandon_after_hours'));

        Payment::query()
            ->whereIn('status', [PaymentStatus::Initiated, PaymentStatus::Pending])
            ->where('created_at', '<=', now()->subSeconds((int) config('payments.polling.after_seconds')))
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinute()))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->each(function (Payment $payment) use ($abandonBefore, &$checked) {
                $result = $this->refresh($payment);
                $checked++;

                if ($result !== 'succeeded' && $payment->created_at->lte($abandonBefore)) {
                    $this->apply($payment, new GatewayStatus(PaymentStatus::Failed, 'ABANDONED'));
                }
            });

        return $checked;
    }

    /** Remboursement d'un paiement encaissé, réservé aux administrateurs. */
    public function refund(Payment $payment): Payment
    {
        $refunded = DB::transaction(function () use ($payment) {
            $order = $this->orders->lockById($payment->order_id);
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! $payment->status->canTransitionTo(PaymentStatus::Refunded)) {
                throw new ConflictHttpException('Seul un paiement encaissé peut être remboursé.');
            }

            try {
                $this->gateways->get($payment->gateway)->refund($payment);
            } catch (GatewayException $e) {
                throw ValidationException::withMessages(['payment' => $e->getMessage()]);
            }

            $this->orders->markRefunded($order);
            $this->tickets->cancelFor($order);
            $payment->forceFill(['status' => PaymentStatus::Refunded])->save();

            Log::notice('Paiement remboursé', ['payment' => $payment->uuid, 'order' => $order->reference]);

            return $payment;
        });

        // Après validation de la transaction : le client est prévenu du remboursement
        $order = Order::query()->findOrFail($refunded->order_id);
        User::query()->findOrFail($order->user_id)->notify(new PaymentRefunded($order, $refunded));

        return $refunded;
    }

    /**
     * Applique un état de l'agrégateur. Les états finaux sont immuables : un rejeu
     * ou une notification tardive n'a aucun effet.
     */
    private function apply(Payment $payment, GatewayStatus $status): string
    {
        $result = DB::transaction(function () use ($payment, $status) {
            $order = $this->orders->lockById($payment->order_id);
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->status->isFinal()) {
                return ['already_final', null];
            }

            $payment->forceFill(['gateway_status' => Str::limit($status->rawStatus, 60, ''), 'last_checked_at' => now()]);

            if ($status->outcome !== PaymentStatus::Succeeded) {
                $payment->forceFill(['status' => $status->outcome])->save();

                return [$status->outcome === PaymentStatus::Failed ? 'failed' : 'pending', null];
            }

            $payment->forceFill([
                'payer_phone_masked' => self::maskPhone($status->payerPhone),
                'operator_reference' => $status->operatorReference !== null ? Str::limit($status->operatorReference, 100, '') : null,
            ]);

            // Montant ou devise différents de ce qui était attendu : bloqué, aucun billet
            if ($status->amount !== $payment->amount || $status->currency !== $payment->currency->value) {
                $payment->forceFill(['status' => PaymentStatus::Disputed])->save();

                return ['amount_mismatch', null];
            }

            $alreadyPaid = $order->payments()
                ->whereKeyNot($payment->id)
                ->whereIn('status', [PaymentStatus::Succeeded, PaymentStatus::Refunded])
                ->exists();

            if ($alreadyPaid || ! $this->orders->markPaid($order)) {
                $payment->forceFill(['status' => PaymentStatus::Disputed])->save();

                return [$alreadyPaid ? 'duplicate_payment' : 'late_payment_no_stock', null];
            }

            $payment->forceFill(['status' => PaymentStatus::Succeeded, 'paid_at' => now()])->save();

            // Commission EVENT SECURE et part de l'organisateur, figées avec la confirmation
            $this->plans->recordSplit($payment, $order->event);

            return ['succeeded', $payment];
        });

        [$outcome, $succeeded] = $result;

        if ($succeeded instanceof Payment) {
            PaymentSucceeded::dispatch($succeeded);
        } elseif (in_array($outcome, ['amount_mismatch', 'duplicate_payment', 'late_payment_no_stock'], true)) {
            // Alerte administrateur : argent encaissé sans billet, à rembourser ou régulariser
            Log::critical('Paiement en litige', ['payment' => $payment->uuid, 'reason' => $outcome]);
        }

        return $outcome;
    }

    private function findByIdempotencyKey(Order $order, string $methodCode, string $key): ?Payment
    {
        $existing = Payment::query()->where('idempotency_key', $key)->first();

        if ($existing !== null && ($existing->order_id !== $order->id || $existing->method_code !== $methodCode)) {
            throw new ConflictHttpException('Cette clé d’idempotence a déjà servi pour une autre opération.');
        }

        return $existing;
    }

    /** Numéro du payeur masqué : seuls l'indicatif et les deux derniers chiffres restent. */
    public static function maskPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === null || strlen($digits) < 6) {
            return null;
        }

        return '+'.substr($digits, 0, 3).' ••• ••• '.substr($digits, -2);
    }

    /**
     * Le journal garde la notification telle quelle, sauf le numéro du payeur, masqué.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function redact(array $payload): array
    {
        if (isset($payload['cel_phone_num']) && is_scalar($payload['cel_phone_num'])) {
            $payload['cel_phone_num'] = '••••'.substr((string) $payload['cel_phone_num'], -2);
        }

        return $payload;
    }
}
