<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Une commande n'est visible que de son acheteur. Pour les autres : 404 (A01, pas d'IDOR).
 */
class OrderPolicy
{
    public function view(User $user, Order $order): Response
    {
        return $order->isOwnedBy($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function cancel(User $user, Order $order): Response
    {
        return $this->view($user, $order);
    }

    public function pay(User $user, Order $order): Response
    {
        return $this->view($user, $order);
    }
}
