<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Models\ExchangeRate;
use Illuminate\Database\Seeder;

/**
 * Taux USD → CDF initial, pour le développement et la démonstration.
 * En production, le taux est saisi par un administrateur (aucune valeur par défaut).
 */
class ExchangeRateSeeder extends Seeder
{
    /** Valeur de démonstration, à remplacer par le taux du jour (EXCHANGE_RATE_USD_CDF). */
    private const DEMO_RATE = '2850';

    public function run(): void
    {
        $rate = env('EXCHANGE_RATE_USD_CDF') ?: (app()->isProduction() ? null : self::DEMO_RATE);
        if ($rate === null || ExchangeRate::parse((string) $rate) === null || ExchangeRate::query()->exists()) {
            return;
        }

        (new ExchangeRate)->forceFill([
            'base' => Currency::USD,
            'quote' => Currency::CDF,
            'rate_scaled' => ExchangeRate::parse((string) $rate),
            'source' => 'seed',
            'effective_at' => now(),
        ])->save();
    }
}
