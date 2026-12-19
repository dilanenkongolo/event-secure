<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Models\ExchangeRate;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'method' => $this->method_code,
            'status' => $this->status->value,
            // Montant réellement débité (CDF si la commande en USD a été convertie)
            'amount' => $this->amount,
            'currency' => $this->currency->value,
            'order_amount' => $this->order_amount,
            'order_currency' => $this->order_currency->value,
            'exchange_rate' => $this->exchange_rate_scaled === null ? null : ExchangeRate::format($this->exchange_rate_scaled),
            // L'URL de paiement n'a de sens que tant que la tentative est ouverte
            'payment_url' => in_array($this->status, [PaymentStatus::Initiated, PaymentStatus::Pending], true)
                ? $this->payment_url
                : null,
            'payer_phone' => $this->payer_phone_masked,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
