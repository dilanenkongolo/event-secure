<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'payable' => $this->isPayable(),
            'currency' => $this->currency->value,
            'total_amount' => $this->total_amount,
            'expires_at' => $this->expires_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'event' => $this->whenLoaded('event', fn () => [
                'uuid' => $this->event->uuid,
                'title' => $this->event->title,
                'starts_at' => $this->event->starts_at->toIso8601String(),
                'venue' => $this->event->relationLoaded('venue') && $this->event->venue
                    ? ['name' => $this->event->venue->name, 'city' => $this->event->venue->city]
                    : null,
            ]),
            'tickets_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $item) => [
                'ticket_type' => [
                    'uuid' => $item->ticketType->uuid,
                    'name' => $item->ticketType->name,
                ],
                'attendee_name' => $item->attendee_name,
                'unit_price' => $item->unit_price,
            ])),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
        ];
    }
}
