<?php

namespace App\Http\Resources;

use App\Models\Event;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Event
 */
class EventResource extends JsonResource
{
    private bool $forOwner = false;

    /** Vue organisateur : statut détaillé et stock interne des types de billets. */
    public function forOwner(): static
    {
        $this->forOwner = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'phase' => $this->phase(),
            'sales_open' => $this->salesOpen(),
            'is_featured' => $this->isFeatured(),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'doors_open_at' => $this->doors_open_at?->toIso8601String(),
            'venue' => $this->whenLoaded('venue', fn () => [
                'uuid' => $this->venue->uuid,
                'name' => $this->venue->name,
                'address' => $this->venue->address,
                'city' => $this->venue->city,
            ]),
            'category' => $this->whenLoaded('category', fn () => [
                'slug' => $this->category->slug,
                'name' => $this->category->name,
            ]),
            'organizer' => $this->whenLoaded('organizer', fn () => [
                'company_name' => $this->organizer->company_name,
            ]),
            'ticket_types' => $this->whenLoaded('ticketTypes', fn () => $this->ticketTypes->map(
                fn ($type) => $this->forOwner
                    ? TicketTypeResource::make($type)->withStock()
                    : TicketTypeResource::make($type)
            )),
            $this->mergeWhen($this->forOwner, fn () => [
                'published_at' => $this->published_at?->toIso8601String(),
                'cancelled_at' => $this->cancelled_at?->toIso8601String(),
                'created_at' => $this->created_at?->toIso8601String(),
                'updated_at' => $this->updated_at?->toIso8601String(),
                'featured_until' => $this->featured_until?->toIso8601String(),
                'plan' => $this->whenLoaded('plan', fn () => [
                    'code' => $this->plan->code,
                    'name' => $this->plan->name,
                    // Commission figée à la publication ; avant, celle de l'offre actuelle
                    'commission_label' => Plan::percent($this->commission_bps ?? $this->plan->commission_bps),
                ]),
                'plan_charge' => $this->whenLoaded('planCharge', fn () => $this->planCharge === null ? null : [
                    'uuid' => $this->planCharge->uuid,
                    'status' => $this->planCharge->status,
                    'amount' => $this->planCharge->amount,
                    'currency' => $this->planCharge->currency->value,
                ]),
            ]),
        ];
    }
}
