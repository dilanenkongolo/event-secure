<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventCancelledNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Prévient chaque acheteur (commande payée) qu'un événement est annulé, une seule fois par compte.
 */
class NotifyEventCancellation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly Event $event) {}

    public function handle(): void
    {
        User::query()
            ->whereIn('id', fn ($q) => $q->select('user_id')->from('orders')
                ->where('event_id', $this->event->id)
                ->where('status', OrderStatus::Paid->value))
            ->orderBy('id')
            ->chunkById(200, fn ($users) => $users->each(
                fn (User $user) => $user->notify(new EventCancelledNotice($this->event))
            ));
    }
}
