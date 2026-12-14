<?php

namespace App\Services\Ticket;

use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Émission des billets nominatifs (M7) : un billet par place d'une commande payée.
 * Idempotente : une commande ne reçoit jamais deux lots de billets.
 */
class TicketIssuer
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly TicketTokenSigner $signer,
        private readonly TicketVault $vault,
    ) {}

    /**
     * Émet les billets d'une commande payée.
     *
     * @return array{0: Collection<int, Ticket>, 1: bool} les billets, et true s'ils viennent d'être émis
     */
    public function issueFor(Order $order): array
    {
        return DB::transaction(function () use ($order) {
            // Le verrou de la commande sérialise deux émissions concurrentes (rejeu du listener)
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = Ticket::query()->where('order_id', $order->id)->orderBy('id')->get();
            if ($existing->isNotEmpty() || $order->status !== OrderStatus::Paid) {
                return [$existing, false];
            }

            $event = Event::withTrashed()->findOrFail($order->event_id);

            $tickets = OrderItem::query()
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->get()
                ->map(fn (OrderItem $item) => $this->create($order, $item, $event, $item->attendee_name));

            Log::info('Billets émis', ['order' => $order->reference, 'count' => $tickets->count()]);

            return [$tickets, true];
        });
    }

    /**
     * Correction du nom par un administrateur : l'ancien billet est annulé (son QR devient
     * inutilisable) et un nouveau billet, avec un nouveau jeton, le remplace.
     */
    public function reissue(Ticket $ticket, string $attendeeName, string $reason, User $admin): Ticket
    {
        return DB::transaction(function () use ($ticket, $attendeeName, $reason, $admin) {
            $old = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($old->status !== TicketStatus::Valid) {
                throw new ConflictHttpException('Seul un billet valide (non utilisé, non annulé) peut être réémis.');
            }

            $old->forceFill(['status' => TicketStatus::Cancelled, 'cancelled_at' => now()])->save();

            $new = $this->create(
                Order::query()->findOrFail($old->order_id),
                OrderItem::query()->findOrFail($old->order_item_id),
                Event::withTrashed()->findOrFail($old->event_id),
                $attendeeName,
            );

            $old->forceFill(['replaced_by_id' => $new->id])->save();

            // Journal d'audit (le module d'audit chaîné viendra s'y brancher)
            Log::notice('Billet réémis par un administrateur', [
                'admin' => $admin->uuid,
                'old_ticket' => $old->uuid,
                'new_ticket' => $new->uuid,
                'old_name' => $old->attendee_name,
                'new_name' => $attendeeName,
                'reason' => $reason,
            ]);

            return $new;
        });
    }

    /** Annule les billets encore valides d'une commande (remboursement). */
    public function cancelFor(Order $order): int
    {
        return Ticket::query()
            ->where('order_id', $order->id)
            ->where('status', TicketStatus::Valid)
            ->update(['status' => TicketStatus::Cancelled->value, 'cancelled_at' => now(), 'updated_at' => now()]);
    }

    private function create(Order $order, OrderItem $item, Event $event, string $attendeeName): Ticket
    {
        $uuid = (string) Str::uuid7();
        $signed = $this->signer->issue($uuid, $event->uuid);

        $ticket = new Ticket;
        $ticket->forceFill([
            'uuid' => $uuid,
            'reference' => $this->newReference(),
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'event_id' => $event->id,
            'attendee_name' => $attendeeName,
            'token_hash' => $signed['nonce_hash'],
            'signing_kid' => $signed['kid'],
            'status' => TicketStatus::Valid,
            'issued_at' => now(),
        ])->save();

        // Écrit dans la transaction : en cas d'échec, le fichier orphelin ne correspond à aucun billet
        $this->vault->put($ticket, $signed['token']);

        return $ticket;
    }

    /** Référence imprimée sur le billet : EVS-XXXX-XXXX. */
    private function newReference(): string
    {
        do {
            $chars = '';
            for ($i = 0; $i < 8; $i++) {
                $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $reference = 'EVS-'.substr($chars, 0, 4).'-'.substr($chars, 4);
        } while (Ticket::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
