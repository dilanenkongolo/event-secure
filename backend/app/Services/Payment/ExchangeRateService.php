<?php

namespace App\Services\Payment;

use App\Enums\Currency;
use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement d'un nouveau taux (administrateur ou commande artisan).
 * Garde-fous contre l'erreur de saisie : bornes plausibles, et confirmation exigée
 * pour un écart important avec le taux précédent.
 */
class ExchangeRateService
{
    public function record(Currency $base, Currency $quote, string $rate, string $source, ?User $by = null, bool $confirmed = false): ExchangeRate
    {
        $scaled = ExchangeRate::parse($rate);
        if ($scaled === null || $scaled <= 0) {
            throw ValidationException::withMessages(['rate' => 'Taux invalide : un nombre positif, 4 décimales au plus (ex. 2850 ou 2850,5).']);
        }

        $pair = "{$base->value}/{$quote->value}";
        $bounds = config("payments.conversion.bounds.{$pair}");
        if ($bounds === null) {
            throw ValidationException::withMessages(['rate' => "Paire de devises non prise en charge : {$pair}."]);
        }

        [$min, $max] = $bounds;
        if ($scaled < $min * ExchangeRate::SCALE || $scaled > $max * ExchangeRate::SCALE) {
            throw ValidationException::withMessages(['rate' => "Taux hors des bornes plausibles ({$min} à {$max} {$quote->value} pour 1 {$base->value})."]);
        }

        $previous = ExchangeRate::query()
            ->where('base', $base->value)->where('quote', $quote->value)
            ->orderByDesc('effective_at')->orderByDesc('id')
            ->first();

        $limit = (int) config('payments.conversion.confirm_change_percent');
        if ($previous !== null && ! $confirmed && abs($scaled - $previous->rate_scaled) * 100 > $previous->rate_scaled * $limit) {
            throw ValidationException::withMessages([
                'confirm' => "Écart de plus de {$limit} % avec le taux précédent ({$previous->display()}). Confirmez pour l'enregistrer.",
            ]);
        }

        $exchangeRate = new ExchangeRate;
        $exchangeRate->forceFill([
            'base' => $base,
            'quote' => $quote,
            'rate_scaled' => $scaled,
            'source' => $source,
            'effective_at' => now(),
            'created_by' => $by?->id,
        ])->save();

        Log::notice('exchange_rate.updated', [
            'pair' => $pair,
            'previous' => $previous?->display(),
            'rate' => $exchangeRate->display(),
            'source' => $source,
            'by' => $by?->uuid,
        ]);

        return $exchangeRate;
    }
}
