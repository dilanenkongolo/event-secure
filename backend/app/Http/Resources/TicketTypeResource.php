<?php

namespace App\Http\Resources;

use App\Models\TicketType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TicketType
 */
class TicketTypeResource extends JsonResource
{
    /** Ajoute les compteurs internes (vendus, réservés) : réservé à l'organisateur propriétaire. */
    private bool $withStock = false;

    public function withStock(): static
    {
        $this->withStock = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'currency' => $this->currency->value,
            'max_per_order' => $this->max_per_order,
            'sale_starts_at' => $this->sale_starts_at?->toIso8601String(),
            'sale_ends_at' => $this->sale_ends_at?->toIso8601String(),
            'available' => $this->available(),
            'on_sale' => $this->isOnSale(),
            $this->mergeWhen($this->withStock, fn () => [
                'quantity_total' => $this->quantity_total,
                'quantity_sold' => $this->quantity_sold,
                'quantity_reserved' => $this->quantity_reserved,
            ]),
        ];
    }
}
