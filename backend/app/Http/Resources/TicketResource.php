<?php

namespace App\Http\Resources;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le jeton n'apparaît jamais ici : le QR est servi à part (GET /tickets/{uuid}/qr).
 *
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'attendee_name' => $this->attendee_name,
            'status' => $this->status->value,
            'category' => $this->whenLoaded('orderItem', fn () => $this->orderItem->ticketType->name),
            'order_reference' => $this->whenLoaded('order', fn () => $this->order->reference),
            'event' => $this->whenLoaded('event', fn () => [
                'uuid' => $this->event->uuid,
                'title' => $this->event->title,
                'starts_at' => $this->event->starts_at->toIso8601String(),
                'doors_open_at' => $this->event->doors_open_at?->toIso8601String(),
                'venue' => $this->event->relationLoaded('venue') && $this->event->venue
                    ? ['name' => $this->event->venue->name, 'city' => $this->event->venue->city]
                    : null,
            ]),
            'issued_at' => $this->issued_at->toIso8601String(),
            'used_at' => $this->used_at?->toIso8601String(),
        ];
    }
}
