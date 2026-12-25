<?php

namespace App\Services\Catalog;

use App\Enums\EventStatus;
use App\Jobs\NotifyEventCancellation;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\OrganizerProfile;
use App\Models\Plan;
use App\Models\Venue;
use App\Services\Billing\PlanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie d'un événement : DRAFT → PUBLISHED → (CANCELLED | ENDED).
 */
class EventService
{
    public function __construct(private readonly PlanService $plans) {}

    /**
     * @param  array<string, mixed>  $data  données validées (venue = uuid, category = slug)
     */
    public function create(OrganizerProfile $organizer, array $data): Event
    {
        $planCode = $data['plan'] ?? Plan::STANDARD;
        unset($data['plan']);

        return DB::transaction(function () use ($organizer, $data, $planCode) {
            $event = new Event($this->mapReferences($data));
            $event->organizer()->associate($organizer);
            $event->status = EventStatus::Draft;
            $event->plan()->associate(Plan::byCode(Plan::STANDARD));
            $event->save();

            // Formule choisie (Premium : frais à payer avant publication)
            $this->plans->assign($event, $planCode);

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Event $event, array $data): Event
    {
        $planCode = $data['plan'] ?? null;
        unset($data['plan']);

        return DB::transaction(function () use ($event, $data, $planCode) {
            $event->fill($this->mapReferences($data))->save();

            if ($planCode !== null) {
                $this->plans->assign($event, $planCode);
            }

            return $event;
        });
    }

    public function publish(Event $event): Event
    {
        return DB::transaction(function () use ($event) {
            /** @var Event $locked */
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== EventStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Seul un brouillon peut être publié.']);
            }

            if ($locked->starts_at->isPast()) {
                throw ValidationException::withMessages(['starts_at' => 'Un événement déjà commencé ne peut pas être publié.']);
            }

            if (! $locked->ticketTypes()->exists()) {
                throw ValidationException::withMessages(['ticket_types' => 'Créez au moins un type de billet avant de publier.']);
            }

            // Conditions de la formule (frais payé, abonnement actif, limites), puis mise à la une
            $this->plans->assertPublishable($locked);
            $this->plans->applyOnPublish($locked);

            $locked->status = EventStatus::Published;
            $locked->published_at = now();
            $locked->save();

            return $locked;
        });
    }

    /**
     * Les remboursements des billets vendus seront déclenchés ici (module Paiements).
     */
    public function cancel(Event $event): Event
    {
        $cancelled = DB::transaction(function () use ($event) {
            /** @var Event $locked */
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [EventStatus::Draft, EventStatus::Published], true) || $locked->ends_at->isPast()) {
                throw ValidationException::withMessages(['status' => 'Cet événement ne peut plus être annulé.']);
            }

            $locked->status = EventStatus::Cancelled;
            $locked->cancelled_at = now();
            $locked->save();

            return $locked;
        });

        // Prévenir les acheteurs, en file d'attente (il peut y en avoir des milliers)
        NotifyEventCancellation::dispatch($cancelled);

        return $cancelled;
    }

    public function delete(Event $event): void
    {
        if ($event->hasSales()) {
            throw ValidationException::withMessages(['event' => 'Un événement ayant des ventes ne peut pas être supprimé.']);
        }

        DB::transaction(function () use ($event) {
            $event->ticketTypes()->delete();
            $event->delete();
        });
    }

    /**
     * Les identifiants publics (uuid, slug) deviennent des clés internes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mapReferences(array $data): array
    {
        if (array_key_exists('venue', $data)) {
            $data['venue_id'] = Venue::query()->where('uuid', $data['venue'])->value('id');
            unset($data['venue']);
        }

        if (array_key_exists('category', $data)) {
            $data['category_id'] = EventCategory::query()->where('slug', $data['category'])->value('id');
            unset($data['category']);
        }

        return $data;
    }
}
