<?php

namespace App\Services\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\TicketType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Transitions d'une commande et mouvements de stock associés.
 * Ordre des verrous, partout : commande, puis paiement, puis types de billets (par id).
 */
class OrderService
{
    /** Annulation par le client d'une commande non payée : les places sont libérées. */
    public function cancel(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            $this->transition($order, OrderStatus::Cancelled);

            $this->moveStock($order, reserved: -1);
            $order->forceFill(['status' => OrderStatus::Cancelled, 'cancelled_at' => now()])->save();

            return $order;
        });
    }

    /**
     * Expire les commandes échues. Une commande dont un paiement est en cours
     * bénéficie d'un délai de grâce, pour ne pas libérer des places en plein paiement.
     */
    public function expireDue(): int
    {
        $grace = now()->subMinutes((int) config('payments.orders.payment_grace_minutes'));

        $ids = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('expires_at', '<=', now())
            ->where(fn ($q) => $q
                ->where('expires_at', '<=', $grace)
                ->orWhereDoesntHave('payments', fn ($p) => $p->whereIn('status', [
                    PaymentStatus::Initiated, PaymentStatus::Pending,
                ])))
            ->orderBy('id')
            ->limit(500)
            ->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            $expired += DB::transaction(function () use ($id) {
                $order = Order::query()->whereKey($id)->lockForUpdate()->first();
                if ($order === null || $order->status !== OrderStatus::Pending || $order->expires_at->isFuture()) {
                    return 0;
                }

                $this->moveStock($order, reserved: -1);
                $order->forceFill(['status' => OrderStatus::Expired])->save();

                return 1;
            });
        }

        return $expired;
    }

    /**
     * Passe une commande (déjà verrouillée par l'appelant) à PAID.
     * PENDING : réservé → vendu. EXPIRED / CANCELLED (paiement tardif) : revendu
     * seulement si toutes les places sont encore libres. Renvoie false sinon.
     */
    public function markPaid(Order $order): bool
    {
        if (! $order->status->canTransitionTo(OrderStatus::Paid)) {
            return false;
        }

        if ($order->status === OrderStatus::Pending) {
            $this->moveStock($order, reserved: -1, sold: +1);
        } else {
            $types = $this->lockTypes($order);
            foreach ($this->quantities($order) as $typeId => $quantity) {
                if ($types[$typeId]->available() < $quantity) {
                    return false;
                }
            }
            $this->moveStock($order, sold: +1, alreadyLocked: true);
        }

        $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now()])->save();

        return true;
    }

    /** Remboursement (commande verrouillée par l'appelant) : les places sont remises en vente. */
    public function markRefunded(Order $order): void
    {
        $this->transition($order, OrderStatus::Refunded);

        $this->moveStock($order, sold: -1);
        $order->forceFill(['status' => OrderStatus::Refunded])->save();
    }

    public function lock(Order $order): Order
    {
        return $this->lockById($order->id);
    }

    public function lockById(int $orderId): Order
    {
        return Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    private function transition(Order $order, OrderStatus $target): void
    {
        if (! $order->status->canTransitionTo($target)) {
            throw new ConflictHttpException(match ($target) {
                OrderStatus::Cancelled => 'Seule une commande en attente de paiement peut être annulée.',
                OrderStatus::Refunded => 'Seule une commande payée peut être remboursée.',
                default => 'Transition de commande refusée.',
            });
        }
    }

    /**
     * Applique un mouvement de stock (signe +1 / -1 par place) à chaque type de billet de la commande.
     */
    private function moveStock(Order $order, int $reserved = 0, int $sold = 0, bool $alreadyLocked = false): void
    {
        if (! $alreadyLocked) {
            $this->lockTypes($order);
        }

        foreach ($this->quantities($order) as $typeId => $quantity) {
            TicketType::withTrashed()->whereKey($typeId)->update([
                'quantity_reserved' => DB::raw('quantity_reserved + '.($reserved * $quantity)),
                'quantity_sold' => DB::raw('quantity_sold + '.($sold * $quantity)),
            ]);
        }
    }

    /** @return Collection<int, TicketType> */
    private function lockTypes(Order $order): Collection
    {
        return TicketType::withTrashed()
            ->whereIn('id', $this->quantities($order)->keys())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /** @return Collection<int, int> quantité par ticket_type_id */
    private function quantities(Order $order): Collection
    {
        return $order->items()->pluck('ticket_type_id')->countBy();
    }
}
