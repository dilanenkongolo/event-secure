<?php

namespace App\Http\Resources;

use App\Models\PlanCharge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlanCharge
 */
class PlanChargeResource extends JsonResource
{
    private bool $forAdmin = false;

    /** Vue administrateur : organisateur concerné et auteur de la validation. */
    public function forAdmin(): static
    {
        $this->forAdmin = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'kind' => $this->kind,
            'status' => $this->status,
            'amount' => $this->amount,
            'currency' => $this->currency->value,
            'plan' => $this->whenLoaded('plan', fn () => ['code' => $this->plan->code, 'name' => $this->plan->name]),
            'event' => $this->whenLoaded('event', fn () => $this->event === null ? null : [
                'uuid' => $this->event->uuid,
                'title' => $this->event->title,
            ]),
            'period_starts_at' => $this->period_starts_at?->toIso8601String(),
            'period_ends_at' => $this->period_ends_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            $this->mergeWhen($this->forAdmin, fn () => [
                'organizer' => $this->whenLoaded('organizer', fn () => ['company_name' => $this->organizer->company_name]),
                'payment_reference' => $this->payment_reference,
                'marked_paid_by' => $this->whenLoaded('marker', fn () => $this->marker?->name),
            ]),
        ];
    }
}
