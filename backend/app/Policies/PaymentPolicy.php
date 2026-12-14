<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PaymentPolicy
{
    public function view(User $user, Payment $payment): Response
    {
        $ownerId = Order::query()->whereKey($payment->order_id)->value('user_id');

        return $ownerId === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
