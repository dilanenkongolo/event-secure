<?php

namespace App\Services\Payment\Data;

use App\Enums\Currency;
use App\Models\ExchangeRate;

/** Montant réellement débité et, s'il y a conversion, le taux appliqué. */
final readonly class ChargeQuote
{
    public function __construct(
        public int $amount,
        public Currency $currency,
        public ?ExchangeRate $rate,
    ) {}
}
