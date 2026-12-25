<?php

namespace App\Services\Billing;

use App\Enums\PaymentStatus;
use App\Models\PaymentMethod;
use App\Models\PlanCharge;
use App\Models\PlanChargePayment;
use App\Models\User;
use App\Services\Payment\CurrencyConverter;
use App\Services\Payment\Data\CheckoutRequest;
use App\Services\Payment\Data\GatewayStatus;
use App\Services\Payment\Exceptions\GatewayException;
use App\Services\Payment\GatewayRegistry;
use App\Services\Payment\PaymentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Paiement en ligne des frais de formule (Premium, mois d'abonnement) par l'agrégateur.
 *
 * Mêmes règles que les commandes : montant figé (et converti USD → CDF) au lancement,
 * clé d'idempotence, notification simple signal, vérification serveur à serveur,
 * états finaux immuables. Le frais n'est marqué payé que si le montant confirmé
 * est exactement celui attendu.
 */
class PlanChargePaymentService
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly CurrencyConverter $converter,
        private readonly PlanService $plans,
    ) {}

    /**
     * @return array{0: PlanChargePayment, 1: bool} la tentative, et true si elle vient d'être créée
     */
    public function initiate(PlanCharge $charge, User $payer, string $methodCode, string $idempotencyKey): array
    {
        if ($existing = $this->findByIdempotencyKey($charge, $methodCode, $idempotencyKey)) {
            return [$existing, false];
        }

        $gateway = $this->gateways->default();
        $method = PaymentMethod::query()->where('code', $methodCode)->first();
        $chargeCurrency = $method === null ? null : $this->converter->chargeCurrency($method, $charge->currency, $gateway->name());
        if ($chargeCurrency === null) {
            throw ValidationException::withMessages(['method' => 'Ce moyen de paiement n’est pas disponible.']);
        }

        try {
            $payment = DB::transaction(function () use ($charge, $payer, $method, $idempotencyKey, $gateway, $chargeCurrency) {
                /** @var PlanCharge $locked */
                $locked = PlanCharge::query()->whereKey($charge->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== PlanCharge::PENDING) {
                    throw new ConflictHttpException('Ce frais n’est plus à payer.');
                }

                $quote = $this->converter->quote($locked->amount, $locked->currency, $chargeCurrency);

                $payment = new PlanChargePayment;
                $payment->forceFill([
                    'plan_charge_id' => $locked->id,
                    'user_id' => $payer->id,
                    'gateway' => $gateway->name(),
                    'method_code' => $method->code,
                    'transaction_id' => PlanChargePayment::TRANSACTION_PREFIX.Str::upper((string) Str::ulid()),
                    'idempotency_key' => $idempotencyKey,
                    'amount' => $quote->amount,
                    'currency' => $quote->currency,
                    'charge_amount' => $locked->amount,
                    'charge_currency' => $locked->currency,
                    'exchange_rate_id' => $quote->rate?->id,
                    'exchange_rate_scaled' => $quote->rate?->rate_scaled,
                    'status' => PaymentStatus::Initiated,
                ])->save();

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            return [$this->findByIdempotencyKey($charge, $methodCode, $idempotencyKey)
                ?? throw new ConflictHttpException('Tentative de paiement en cours, réessayez.'), false];
        }

        $label = $charge->kind === PlanCharge::KIND_MONTHLY ? 'Abonnement EVENT SECURE (1 mois)' : 'Formule Premium EVENT SECURE';

        try {
            $initiated = $gateway->initiate(new CheckoutRequest(
                transactionId: $payment->transaction_id,
                amount: $payment->amount,
                currency: $payment->currency,
                description: $label,
                returnUrl: str_replace('{payment}', $payment->uuid, (string) config('payments.charge_return_url')),
                channel: $method->channel,
                reference: $charge->uuid,
                customerId: $payer->uuid,
                customerName: $payer->name,
                customerEmail: $payer->email,
                customerPhone: $payer->phone,
            ));
        } catch (GatewayException $e) {
            Log::error('Initialisation de paiement de frais échouée', ['payment' => $payment->uuid, 'error' => $e->getMessage()]);
            $payment->forceFill(['status' => PaymentStatus::Failed, 'gateway_status' => 'INIT_ERROR'])->save();

            throw new HttpException(502, 'Le service de paiement est momentanément indisponible. Réessayez dans quelques instants.');
        }

        $payment->forceFill(['status' => PaymentStatus::Pending, 'payment_url' => $initiated->paymentUrl])->save();

        Log::info('plan_charge_payment.initiated', [
            'payment' => $payment->uuid,
            'charge' => $charge->uuid,
            'charged' => "{$payment->amount} {$payment->currency->value}",
        ]);

        return [$payment, true];
    }

    public function findByTransaction(string $gateway, string $transactionId): ?PlanChargePayment
    {
        return PlanChargePayment::query()->where('gateway', $gateway)->where('transaction_id', $transactionId)->first();
    }

    /** Interroge l'agrégateur et applique l'état obtenu. */
    public function refresh(PlanChargePayment $payment): string
    {
        if ($payment->status->isFinal()) {
            return 'already_final';
        }

        try {
            $status = $this->gateways->get($payment->gateway)->fetchStatus($payment->transaction_id);
        } catch (GatewayException $e) {
            Log::warning('Vérification de paiement de frais impossible', ['payment' => $payment->uuid, 'error' => $e->getMessage()]);
            $payment->forceFill(['last_checked_at' => now()])->save();

            return 'check_failed';
        }

        return $this->apply($payment, $status);
    }

    /** Paiements de frais restés sans réponse : revérifiés, puis abandonnés après le délai. */
    public function pollPending(): int
    {
        $checked = 0;
        $abandonBefore = now()->subHours((int) config('payments.polling.abandon_after_hours'));

        PlanChargePayment::query()
            ->whereIn('status', [PaymentStatus::Initiated, PaymentStatus::Pending])
            ->where('created_at', '<=', now()->subSeconds((int) config('payments.polling.after_seconds')))
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinute()))
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->each(function (PlanChargePayment $payment) use ($abandonBefore, &$checked) {
                $result = $this->refresh($payment);
                $checked++;

                if ($result !== 'succeeded' && $payment->created_at->lte($abandonBefore)) {
                    $this->apply($payment, new GatewayStatus(PaymentStatus::Failed, 'ABANDONED'));
                }
            });

        return $checked;
    }

    private function apply(PlanChargePayment $payment, GatewayStatus $status): string
    {
        [$outcome, $succeeded] = DB::transaction(function () use ($payment, $status) {
            /** @var PlanChargePayment $payment */
            $payment = PlanChargePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->status->isFinal()) {
                return ['already_final', null];
            }

            $payment->forceFill(['gateway_status' => Str::limit($status->rawStatus, 60, ''), 'last_checked_at' => now()]);

            if ($status->outcome !== PaymentStatus::Succeeded) {
                $payment->forceFill(['status' => $status->outcome])->save();

                return [$status->outcome === PaymentStatus::Failed ? 'failed' : 'pending', null];
            }

            $payment->forceFill([
                'payer_phone_masked' => PaymentService::maskPhone($status->payerPhone),
                'operator_reference' => $status->operatorReference !== null ? Str::limit($status->operatorReference, 100, '') : null,
            ]);

            if ($status->amount !== $payment->amount || $status->currency !== $payment->currency->value) {
                $payment->forceFill(['status' => PaymentStatus::Disputed])->save();

                return ['amount_mismatch', null];
            }

            /** @var PlanCharge $charge */
            $charge = PlanCharge::query()->whereKey($payment->plan_charge_id)->lockForUpdate()->firstOrFail();

            // Frais déjà réglé (autre tentative, validation manuelle) ou annulé : argent encaissé sans effet
            if ($charge->status !== PlanCharge::PENDING) {
                $payment->forceFill(['status' => PaymentStatus::Disputed])->save();

                return ['charge_not_pending', null];
            }

            $payment->forceFill(['status' => PaymentStatus::Succeeded, 'paid_at' => now()])->save();
            $this->plans->markPaid($charge, null, Str::limit("{$payment->gateway} {$payment->transaction_id}", 100, ''));

            return ['succeeded', $payment];
        });

        if ($succeeded instanceof PlanChargePayment) {
            Log::info('plan_charge_payment.succeeded', ['payment' => $succeeded->uuid]);
        } elseif (in_array($outcome, ['amount_mismatch', 'charge_not_pending'], true)) {
            Log::critical('Paiement de frais en litige', ['payment' => $payment->uuid, 'reason' => $outcome]);
        }

        return $outcome;
    }

    private function findByIdempotencyKey(PlanCharge $charge, string $methodCode, string $key): ?PlanChargePayment
    {
        $payment = PlanChargePayment::query()->where('idempotency_key', $key)->first();

        if ($payment !== null && ($payment->plan_charge_id !== $charge->id || $payment->method_code !== $methodCode)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Cette clé a déjà servi pour une autre tentative.']);
        }

        return $payment;
    }
}
