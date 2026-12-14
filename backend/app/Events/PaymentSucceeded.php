<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Paiement confirmé par l'agrégateur et commande passée à PAID.
 * Émis après validation de la transaction ; l'émission des billets (M7) s'y abonnera.
 */
class PaymentSucceeded
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment) {}
}
