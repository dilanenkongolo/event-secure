<?php

namespace App\Http\Resources;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Plan
 */
class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'tagline' => $this->tagline,
            'commission_bps' => $this->commission_bps,
            'commission_label' => $this->commissionLabel(),
            'fee_amount' => $this->fee_amount,
            'fee_currency' => $this->fee_currency->value,
            'billing' => $this->billing,
            'featured' => $this->featured,
            'featured_days' => $this->featured_days,
            'max_events' => $this->max_events,
            'max_tickets_per_event' => $this->max_tickets_per_event,
            'mobile_money_only' => $this->mobile_money_only,
            'features' => $this->features,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
