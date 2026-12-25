<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Partage d'un paiement encaissé : commission EVENT SECURE et part de l'organisateur.
 * Écrit une seule fois, dans la transaction qui confirme le paiement.
 */
class PaymentSplit extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'commission_bps' => 'integer',
            'gross_amount' => 'integer',
            'platform_amount' => 'integer',
            'organizer_amount' => 'integer',
            'currency' => Currency::class,
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Commission arrondie au plus proche (demi vers le haut), en unités mineures. */
    public static function commission(int $gross, int $bps): int
    {
        return intdiv($gross * $bps + 5000, 10000);
    }
}
