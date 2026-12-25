<?php

namespace App\Services\Catalog;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Services\Billing\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Types de billets et quotas (M4).
 *
 * Les modifications se font sous SELECT … FOR UPDATE : une réservation concurrente
 * ne peut pas s'intercaler entre la vérification du stock et l'écriture.
 * La contrainte CHECK de la table reste le dernier rempart contre la survente.
 */
class TicketTypeService
{
    public function __construct(private readonly PlanService $plans) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Event $event, array $data): TicketType
    {
        $data['max_per_order'] ??= min(10, (int) $data['quantity_total']);

        $this->assertSaleWindow($data['sale_starts_at'] ?? null, $data['sale_ends_at'] ?? null);

        // Plafond de billets de la formule (Découverte)
        $this->plans->assertTicketLimit($event->plan, $this->plans->ticketTotal($event) + (int) $data['quantity_total']);

        return $event->ticketTypes()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TicketType $ticketType, array $data): TicketType
    {
        return DB::transaction(function () use ($ticketType, $data) {
            /** @var TicketType $locked */
            $locked = TicketType::query()->whereKey($ticketType->id)->lockForUpdate()->firstOrFail();

            $errors = [];

            if ($locked->hasSales()) {
                if (array_key_exists('price', $data) && (int) $data['price'] !== $locked->price) {
                    $errors['price'] = 'Le prix ne peut plus être modifié : des billets de ce type ont été vendus ou réservés.';
                }
                if (array_key_exists('currency', $data) && $data['currency'] !== $locked->currency->value) {
                    $errors['currency'] = 'La devise ne peut plus être modifiée : des billets de ce type ont été vendus ou réservés.';
                }
            }

            $total = (int) ($data['quantity_total'] ?? $locked->quantity_total);
            $committed = $locked->quantity_sold + $locked->quantity_reserved;

            if ($total < $committed) {
                $errors['quantity_total'] = "La quantité totale ne peut pas descendre sous {$committed} (billets vendus ou réservés).";
            }

            $maxPerOrder = (int) ($data['max_per_order'] ?? $locked->max_per_order);
            if ($maxPerOrder > $total) {
                $errors['max_per_order'] = 'Le maximum par commande ne peut pas dépasser la quantité totale.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $event = $locked->event;
            $this->plans->assertTicketLimit($event->plan, $this->plans->ticketTotal($event, $locked->id) + $total);

            $this->assertSaleWindow(
                array_key_exists('sale_starts_at', $data) ? $data['sale_starts_at'] : $locked->sale_starts_at,
                array_key_exists('sale_ends_at', $data) ? $data['sale_ends_at'] : $locked->sale_ends_at,
            );

            $locked->fill($data)->save();

            return $locked;
        });
    }

    public function delete(TicketType $ticketType): void
    {
        DB::transaction(function () use ($ticketType) {
            /** @var TicketType $locked */
            $locked = TicketType::query()->whereKey($ticketType->id)->lockForUpdate()->firstOrFail();

            if ($locked->hasSales()) {
                throw ValidationException::withMessages(['ticket_type' => 'Un type de billet vendu ou réservé ne peut pas être supprimé.']);
            }

            $event = $locked->event;
            if ($event->status === EventStatus::Published && $event->ticketTypes()->count() === 1) {
                throw ValidationException::withMessages(['ticket_type' => 'Un événement publié doit garder au moins un type de billet.']);
            }

            $locked->delete();
        });
    }

    private function assertSaleWindow(mixed $startsAt, mixed $endsAt): void
    {
        if ($startsAt === null || $endsAt === null) {
            return;
        }

        if (CarbonImmutable::parse($endsAt)->lte(CarbonImmutable::parse($startsAt))) {
            throw ValidationException::withMessages(['sale_ends_at' => 'La fin de vente doit être postérieure au début de vente.']);
        }
    }
}
