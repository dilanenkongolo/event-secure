<?php

namespace App\Listeners;

use App\Events\PaymentSucceeded;
use App\Models\Order;
use App\Models\User;
use App\Notifications\TicketsIssued;
use App\Services\Ticket\TicketIssuer;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Paiement confirmé → émission des billets, en file d'attente.
 * Rejouable sans risque : l'émission est idempotente, et la commande
 * tickets:issue-missing rattrape un échec définitif.
 */
class IssueTickets implements ShouldQueue
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(private readonly TicketIssuer $issuer) {}

    public function handle(PaymentSucceeded $event): void
    {
        $order = Order::query()->findOrFail($event->payment->order_id);

        [$tickets, $issued] = $this->issuer->issueFor($order);

        if ($issued && $tickets->isNotEmpty()) {
            User::query()->findOrFail($order->user_id)->notify(new TicketsIssued($order));
        }
    }
}
