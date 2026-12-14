<?php

namespace App\Services\Order;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Réservation des places d'une commande (M5).
 *
 * Tout se passe dans une transaction : les types de billets sont verrouillés
 * (SELECT … FOR UPDATE, toujours dans l'ordre des id pour éviter les interblocages),
 * le stock est vérifié puis quantity_reserved incrémenté. La contrainte CHECK de
 * ticket_types refuse de toute façon une survente. Le prix vient de la base, jamais du navigateur.
 */
class ReservationService
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * @param  list<array{ticket_type: string, attendee_name: string}>  $lines
     */
    public function reserve(User $user, Event $event, array $lines): Order
    {
        $maxPerOrder = (int) config('payments.orders.max_tickets_per_order');
        if (count($lines) > $maxPerOrder) {
            $this->fail("Au plus {$maxPerOrder} billets par commande.");
        }

        /** @var Collection<string, int> $quantities */
        $quantities = collect($lines)->countBy(fn (array $line) => strtolower($line['ticket_type']));

        return DB::transaction(function () use ($user, $event, $lines, $quantities) {
            // Sérialise les commandes d'un même compte : le plafond par compte ne peut pas être contourné en parallèle
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            // Verrou partagé : l'événement ne peut pas être annulé pendant la réservation
            $event = Event::query()->whereKey($event->id)->sharedLock()->firstOrFail();
            if ($event->status !== EventStatus::Published || $event->starts_at->isPast()) {
                $this->fail('Cet événement n’est pas ou plus en vente.');
            }

            /** @var Collection<string, TicketType> $types */
            $types = TicketType::query()
                ->where('event_id', $event->id)
                ->whereIn('uuid', $quantities->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (TicketType $type) => strtolower($type->uuid));

            if ($types->count() !== $quantities->count()) {
                $this->fail('Type de billet inconnu pour cet événement.');
            }

            if ($types->pluck('currency')->unique()->count() > 1) {
                $this->fail('Une commande ne peut contenir qu’une seule devise.');
            }

            foreach ($quantities as $uuid => $quantity) {
                $type = $types[$uuid];
                $now = now();

                if (($type->sale_starts_at && $type->sale_starts_at->gt($now)) || ($type->sale_ends_at && $type->sale_ends_at->lte($now))) {
                    $this->fail("« {$type->name} » n’est pas en vente actuellement.");
                }
                if ($quantity > $type->max_per_order) {
                    $this->fail("« {$type->name} » : au plus {$type->max_per_order} billets par commande.");
                }
                if ($quantity > $type->available()) {
                    $this->fail("« {$type->name} » : plus que {$type->available()} place(s) disponible(s).");
                }
            }

            $this->assertAccountCap($user, $event, count($lines));

            $currency = $types->first()->currency;
            $total = $quantities->reduce(fn (int $sum, int $qty, string $uuid) => $sum + $types[$uuid]->price * $qty, 0);

            $order = new Order;
            $order->forceFill([
                'user_id' => $user->id,
                'event_id' => $event->id,
                'reference' => $this->newReference(),
                'currency' => $currency,
                'total_amount' => $total,
                'status' => OrderStatus::Pending,
                'expires_at' => now()->addMinutes((int) config('payments.orders.ttl_minutes')),
            ])->save();

            foreach ($lines as $line) {
                $type = $types[strtolower($line['ticket_type'])];
                (new OrderItem)->forceFill([
                    'order_id' => $order->id,
                    'ticket_type_id' => $type->id,
                    'attendee_name' => $line['attendee_name'],
                    'unit_price' => $type->price,
                    'currency' => $currency,
                ])->save();
            }

            foreach ($quantities as $uuid => $quantity) {
                TicketType::query()->whereKey($types[$uuid]->id)->increment('quantity_reserved', $quantity);
            }

            return $order;
        });
    }

    /** Anti-accaparement : billets en attente ou payés du compte pour cet événement. */
    private function assertAccountCap(User $user, Event $event, int $requested): void
    {
        $cap = (int) config('payments.orders.max_tickets_per_account_per_event');

        $held = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.user_id', $user->id)
            ->where('orders.event_id', $event->id)
            ->whereIn('orders.status', [OrderStatus::Pending->value, OrderStatus::Paid->value])
            ->count();

        if ($held + $requested > $cap) {
            $this->fail("Au plus {$cap} billets par compte pour cet événement (vous en détenez déjà {$held}).");
        }
    }

    /** Référence lisible au guichet : EVS-XXXX-XXXX (31^8 ≈ 8,5·10^11 combinaisons). */
    private function newReference(): string
    {
        do {
            $chars = '';
            for ($i = 0; $i < 8; $i++) {
                $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $reference = 'EVS-'.substr($chars, 0, 4).'-'.substr($chars, 4);
        } while (Order::query()->where('reference', $reference)->exists());

        return $reference;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }
}
