<?php

namespace App\Services\Billing;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\OrganizerProfile;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentSplit;
use App\Models\Plan;
use App\Models\PlanCharge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Formules organisateur (M12) : choix de la formule d'un événement, conditions de publication,
 * frais Premium et abonnement, mise « à la une » et commission prélevée sur chaque paiement.
 *
 * - Découverte : 0 %, un seul événement, billets plafonnés, Mobile Money uniquement.
 * - Standard : commission seule.
 * - Premium : frais par événement + commission réduite, à la une N jours après publication.
 * - Abonnement : frais mensuels + commission réduite, événements à la une pendant toute la vente.
 */
class PlanService
{
    /**
     * Formule choisie pour un brouillon. Premium crée le frais à payer ; quitter Premium l'annule.
     */
    public function assign(Event $event, string $code): void
    {
        $plan = Plan::query()->where('code', $code)->first();

        if ($plan === null || ! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => 'Cette formule n’est pas proposée actuellement.']);
        }

        if ($event->exists && $event->plan_id === $plan->id) {
            return;
        }

        if ($event->exists && $event->status !== EventStatus::Draft) {
            throw ValidationException::withMessages(['plan' => 'La formule ne peut plus être changée après la publication.']);
        }

        $this->assertTicketLimit($plan, $event->exists ? $this->ticketTotal($event) : 0);

        DB::transaction(function () use ($event, $plan) {
            if ($event->exists) {
                $current = PlanCharge::query()
                    ->where('event_id', $event->id)
                    ->where('status', '<>', PlanCharge::CANCELLED)
                    ->lockForUpdate()
                    ->first();

                if ($current?->status === PlanCharge::PAID) {
                    throw ValidationException::withMessages(['plan' => 'Les frais Premium de cet événement sont déjà payés : la formule ne peut plus changer.']);
                }

                $current?->forceFill(['status' => PlanCharge::CANCELLED])->save();
            }

            $event->plan()->associate($plan);
            $event->save();

            if ($plan->billing === Plan::BILLING_PER_EVENT) {
                $charge = new PlanCharge;
                $charge->forceFill([
                    'organizer_id' => $event->organizer_id,
                    'plan_id' => $plan->id,
                    'event_id' => $event->id,
                    'kind' => PlanCharge::KIND_PER_EVENT,
                    'amount' => $plan->fee_amount,
                    'currency' => $plan->fee_currency,
                ])->save();
            }
        });
    }

    /**
     * Conditions de la formule, vérifiées sous verrou au moment de la publication.
     */
    public function assertPublishable(Event $event): void
    {
        $plan = $event->plan;

        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => "La formule {$plan->name} n’est plus proposée : choisissez-en une autre."]);
        }

        if ($plan->max_events !== null) {
            $used = Event::query()
                ->where('organizer_id', $event->organizer_id)
                ->where('plan_id', $plan->id)
                ->whereKeyNot($event->id)
                ->whereNotNull('published_at')
                ->withTrashed()
                ->count();

            if ($used >= $plan->max_events) {
                throw ValidationException::withMessages(['plan' => "La formule {$plan->name} est limitée à {$plan->max_events} événement(s) : choisissez une autre formule."]);
            }
        }

        $this->assertTicketLimit($plan, $this->ticketTotal($event));

        if ($plan->billing === Plan::BILLING_PER_EVENT) {
            $paid = PlanCharge::query()->where('event_id', $event->id)->where('status', PlanCharge::PAID)->exists();
            if (! $paid) {
                throw ValidationException::withMessages(['plan' => "Les frais {$plan->name} de cet événement doivent être payés avant la publication."]);
            }
        }

        if ($plan->billing === Plan::BILLING_MONTHLY && $event->organizer->activeSubscription() === null) {
            throw ValidationException::withMessages(['plan' => 'Votre abonnement n’est pas actif : renouvelez-le ou choisissez une autre formule.']);
        }
    }

    /**
     * À la publication : commission figée et période « à la une ».
     */
    public function applyOnPublish(Event $event): void
    {
        $plan = $event->plan;

        $event->commission_bps = $plan->commission_bps;
        $event->featured_until = $this->featuredUntil($plan, $event, CarbonImmutable::now());
    }

    /**
     * Plafond de billets de la formule (Découverte), pour le total après modification.
     */
    public function assertTicketLimit(Plan $plan, int $total): void
    {
        if ($plan->max_tickets_per_event !== null && $total > $plan->max_tickets_per_event) {
            throw ValidationException::withMessages([
                'quantity_total' => "La formule {$plan->name} est limitée à {$plan->max_tickets_per_event} billets par événement.",
            ]);
        }
    }

    public function ticketTotal(Event $event, ?int $excludingTypeId = null): int
    {
        return (int) $event->ticketTypes()
            ->when($excludingTypeId !== null, fn ($q) => $q->whereKeyNot($excludingTypeId))
            ->sum('quantity_total');
    }

    /** Découverte : paiement par Mobile Money uniquement. */
    public function allowsChannel(Event $event, string $channel): bool
    {
        return ! $event->plan->mobile_money_only || $channel === PaymentMethod::CHANNEL_MOBILE_MONEY;
    }

    /**
     * Demande d'abonnement : un frais mensuel en attente de paiement (un seul à la fois).
     */
    public function requestSubscription(OrganizerProfile $organizer): PlanCharge
    {
        $plan = Plan::byCode(Plan::SUBSCRIPTION);
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => 'L’abonnement n’est pas proposé actuellement.']);
        }

        return DB::transaction(function () use ($organizer, $plan) {
            OrganizerProfile::query()->whereKey($organizer->id)->lockForUpdate()->first();

            $pending = $organizer->planCharges()
                ->where('kind', PlanCharge::KIND_MONTHLY)
                ->where('status', PlanCharge::PENDING)
                ->first();

            if ($pending !== null) {
                return $pending;
            }

            $charge = new PlanCharge;
            $charge->forceFill([
                'organizer_id' => $organizer->id,
                'plan_id' => $plan->id,
                'kind' => PlanCharge::KIND_MONTHLY,
                'amount' => $plan->fee_amount,
                'currency' => $plan->fee_currency,
            ])->save();

            Log::info('plan_charge.requested', ['charge' => $charge->uuid, 'organizer' => $organizer->uuid, 'kind' => $charge->kind]);

            return $charge;
        });
    }

    /**
     * Frais encaissé (paiement en ligne, ou espèces / virement validés par un administrateur).
     * Abonnement : le mois commence maintenant, ou à la fin du mois déjà payé.
     */
    public function markPaid(PlanCharge $charge, ?User $admin = null, ?string $reference = null): PlanCharge
    {
        $paid = DB::transaction(function () use ($charge, $admin, $reference) {
            /** @var PlanCharge $locked */
            $locked = PlanCharge::query()->whereKey($charge->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PlanCharge::PENDING) {
                throw new ConflictHttpException('Ce frais n’est plus en attente de paiement.');
            }

            $now = CarbonImmutable::now();
            $attributes = [
                'status' => PlanCharge::PAID,
                'paid_at' => $now,
                'payment_reference' => $reference,
                'marked_paid_by' => $admin?->id,
            ];

            if ($locked->kind === PlanCharge::KIND_MONTHLY) {
                OrganizerProfile::query()->whereKey($locked->organizer_id)->lockForUpdate()->first();

                $lastEnd = PlanCharge::query()
                    ->where('organizer_id', $locked->organizer_id)
                    ->where('kind', PlanCharge::KIND_MONTHLY)
                    ->where('status', PlanCharge::PAID)
                    ->max('period_ends_at');

                $start = $lastEnd !== null && CarbonImmutable::parse($lastEnd)->isFuture() ? CarbonImmutable::parse($lastEnd) : $now;
                $attributes['period_starts_at'] = $start;
                $attributes['period_ends_at'] = $start->addMonthNoOverflow();
            }

            $locked->forceFill($attributes)->save();

            return $locked;
        });

        if ($paid->kind === PlanCharge::KIND_MONTHLY) {
            $this->refreshSubscriptionFeatures($paid->organizer);
        }

        Log::info('plan_charge.paid', [
            'charge' => $paid->uuid,
            'kind' => $paid->kind,
            'amount' => "{$paid->amount} {$paid->currency->value}",
            'by' => $admin?->uuid ?? 'gateway',
        ]);

        return $paid;
    }

    public function cancel(PlanCharge $charge): PlanCharge
    {
        return DB::transaction(function () use ($charge) {
            /** @var PlanCharge $locked */
            $locked = PlanCharge::query()->whereKey($charge->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PlanCharge::PENDING) {
                throw new ConflictHttpException('Seul un frais en attente peut être annulé.');
            }

            // Un frais Premium annulé ramène le brouillon à la formule Standard
            if ($locked->kind === PlanCharge::KIND_PER_EVENT) {
                Event::query()->whereKey($locked->event_id)->where('status', EventStatus::Draft->value)
                    ->update(['plan_id' => Plan::byCode(Plan::STANDARD)->id]);
            }

            $locked->forceFill(['status' => PlanCharge::CANCELLED])->save();

            return $locked;
        });
    }

    /**
     * Abonnement actif : les événements publiés en formule Abonnement sont à la une jusqu'à leur fin.
     * Abonnement échu : ils ne le sont plus (et la commission Standard s'applique à leurs ventes).
     */
    public function refreshSubscriptionFeatures(OrganizerProfile $organizer): int
    {
        $planId = Plan::byCode(Plan::SUBSCRIPTION)->id;
        $events = Event::query()
            ->where('organizer_id', $organizer->id)
            ->where('plan_id', $planId)
            ->where('status', EventStatus::Published->value)
            ->where('ends_at', '>', now());

        if ($organizer->activeSubscription() !== null) {
            return $events->whereNull('featured_until')->update(['featured_until' => DB::raw('ends_at')]);
        }

        return $events->whereNotNull('featured_until')->update(['featured_until' => null]);
    }

    /** Tâche planifiée : retire la mise à la une des abonnements échus. */
    public function expireSubscriptions(): int
    {
        $planId = Plan::byCode(Plan::SUBSCRIPTION)->id;

        return OrganizerProfile::query()
            ->whereHas('events', fn ($q) => $q->where('plan_id', $planId)->whereNotNull('featured_until'))
            ->get()
            ->sum(fn (OrganizerProfile $organizer) => $organizer->activeSubscription() === null
                ? $this->refreshSubscriptionFeatures($organizer)
                : 0);
    }

    /**
     * Partage d'un paiement confirmé, dans la transaction qui le confirme.
     * Abonnement échu au moment du paiement : commission de la formule Standard.
     */
    public function recordSplit(Payment $payment, Event $event): PaymentSplit
    {
        $plan = $event->plan;
        $bps = $event->commission_bps ?? $plan->commission_bps;
        $planCode = $plan->code;

        if ($plan->billing === Plan::BILLING_MONTHLY && $event->organizer->activeSubscription() === null) {
            $bps = Plan::byCode(Plan::STANDARD)->commission_bps;
            $planCode = Plan::STANDARD;
        }

        $platform = PaymentSplit::commission($payment->amount, $bps);

        $split = new PaymentSplit;
        $split->forceFill([
            'payment_id' => $payment->id,
            'event_id' => $event->id,
            'organizer_id' => $event->organizer_id,
            'plan_code' => $planCode,
            'commission_bps' => $bps,
            'gross_amount' => $payment->amount,
            'platform_amount' => $platform,
            'organizer_amount' => $payment->amount - $platform,
            'currency' => $payment->currency,
        ])->save();

        return $split;
    }

    private function featuredUntil(Plan $plan, Event $event, CarbonImmutable $from): ?CarbonImmutable
    {
        return match ($plan->featured) {
            Plan::FEATURED_DAYS => $from->addDays($plan->featured_days)->min($event->ends_at),
            Plan::FEATURED_SALE => $event->organizer->activeSubscription() !== null ? $event->ends_at : null,
            default => null,
        };
    }
}
