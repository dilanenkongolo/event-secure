<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Paiement confirmé par l'agrégateur et commande passée à PAID.
 * Émis après validation de la transaction ; l'émission des billets (M7) s'y abonnera.
 */
class PaymentSucceeded
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Payment $payment) {}
}
