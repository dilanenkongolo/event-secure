<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Un billet n'est visible que de l'acheteur de la commande. Pour les autres : 404.
 */
class TicketPolicy
{
    public function view(User $user, Ticket $ticket): Response
    {
        $ownerId = $ticket->relationLoaded('order')
            ? $ticket->order->user_id
            : Order::query()->whereKey($ticket->order_id)->value('user_id');

        return $ownerId === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
