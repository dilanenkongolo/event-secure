<?php

namespace App\Http\Resources;

use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentMethod
 */
class PaymentMethodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'channel' => $this->channel,
            'currencies' => $this->currencies,
            // Devise réellement débitée pour la commande demandée (renseignée par le contrôleur)
            'charge_currency' => $this->getAttribute('charge_currency'),
        ];
    }
}
