<?php

namespace Tests\Concerns;

use App\Models\Event;
use App\Models\Order;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Raccourcis pour créer des événements en vente et des commandes via l'API.
 */
trait BuildsOrders
{
    protected function eventOnSale(array $ticketType = []): TicketType
    {
        $event = Event::factory()->published()->create();

        return TicketType::factory()->for($event)->create($ticketType);
    }

    /**
     * @param  array<string, int>  $quantities  uuid du type => nombre de billets
     */
    protected function placeOrder(User $user, Event $event, array $quantities): TestResponse
    {
        $items = [];
        foreach ($quantities as $uuid => $quantity) {
            for ($i = 1; $i <= $quantity; $i++) {
                $items[] = ['ticket_type' => $uuid, 'attendee_name' => 'Participant '.chr(64 + $i)];
            }
        }

        return $this->actingAs($user)->postJson('/api/v1/orders', ['event' => $event->uuid, 'items' => $items]);
    }

    protected function orderFor(User $user, TicketType $type, int $quantity = 2): Order
    {
        $uuid = $this->placeOrder($user, $type->event, [$type->uuid => $quantity])
            ->assertCreated()
            ->json('data.uuid');

        return Order::query()->where('uuid', $uuid)->firstOrFail();
    }
}
