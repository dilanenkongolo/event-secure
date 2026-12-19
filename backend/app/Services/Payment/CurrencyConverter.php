<?php

namespace App\Services\Payment;

use App\Enums\Currency;
use App\Models\ExchangeRate;
use App\Models\PaymentMethod;
use App\Services\Payment\Data\ChargeQuote;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Choix de la devise débitée et conversion du montant.
 *
 * CinetPay RDC n'encaisse qu'en CDF : une commande en USD est débitée en CDF au taux en vigueur.
 * - Le taux vient de la table exchange_rates (saisi par un administrateur) ; trop ancien, il est refusé.
 * - La conversion arrondit toujours au-dessus (jamais d'encaissement inférieur au prix), puis au
 *   multiple exigé par l'agrégateur.
 * - Calcul en entiers uniquement.
 */
class CurrencyConverter
{
    /**
     * Devise dans laquelle ce moyen de paiement débitera une commande, ou null s'il ne peut pas.
     * La devise de la commande est préférée ; sinon une devise débitable avec un taux valide.
     */
    public function chargeCurrency(PaymentMethod $method, Currency $orderCurrency, string $gateway): ?Currency
    {
        if (! $method->is_active) {
            return null;
        }

        $chargeable = array_values(array_intersect($method->currencies, $this->gatewayCurrencies($gateway)));

        if (in_array($orderCurrency->value, $chargeable, true)) {
            return $orderCurrency;
        }

        foreach ($chargeable as $code) {
            if ($this->current($orderCurrency, Currency::from($code)) !== null) {
                return Currency::from($code);
            }
        }

        return null;
    }

    /**
     * Montant à débiter. Lève une erreur de validation si la conversion est impossible.
     */
    public function quote(int $amount, Currency $from, Currency $to): ChargeQuote
    {
        if ($from === $to) {
            return new ChargeQuote($amount, $to, null);
        }

        $rate = $this->current($from, $to) ?? throw ValidationException::withMessages([
            'method' => "Le paiement d'une commande en {$from->value} est momentanément indisponible : le taux de change {$from->value}/{$to->value} n'est pas à jour.",
        ]);

        return new ChargeQuote($this->convert($amount, $rate->rate_scaled, $to), $to, $rate);
    }

    /**
     * Taux en vigueur, ou null s'il n'existe pas ou a dépassé l'âge maximal (alerte journalisée).
     */
    public function current(Currency $base, Currency $quote): ?ExchangeRate
    {
        $rate = ExchangeRate::query()
            ->where('base', $base->value)
            ->where('quote', $quote->value)
            ->where('effective_at', '<=', now())
            ->orderByDesc('effective_at')
            ->orderByDesc('id')
            ->first();

        if ($rate === null) {
            return null;
        }

        $maxAge = (int) config('payments.conversion.max_rate_age_hours');
        if ($rate->effective_at->lt(now()->subHours($maxAge))) {
            Log::critical('exchange_rate.stale', ['pair' => "{$base->value}/{$quote->value}", 'effective_at' => $rate->effective_at->toIso8601String()]);

            return null;
        }

        return $rate;
    }

    /**
     * Montant en unités mineures de la devise d'origine → unités mineures de la devise débitée,
     * arrondi au-dessus puis au multiple exigé (ex. 5 CDF).
     */
    public function convert(int $amount, int $rateScaled, Currency $to): int
    {
        $converted = intdiv($amount * $rateScaled + ExchangeRate::SCALE - 1, ExchangeRate::SCALE);
        $step = (int) (config("payments.conversion.rounding.{$to->value}") ?? 1);

        return $step > 1 ? intdiv($converted + $step - 1, $step) * $step : $converted;
    }

    /** @return list<string> */
    private function gatewayCurrencies(string $gateway): array
    {
        return (array) config("payments.gateways.{$gateway}.charge_currencies", []);
    }
}
