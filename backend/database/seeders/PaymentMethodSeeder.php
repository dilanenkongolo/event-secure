<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * Moyens de paiement proposés en RDC, encaissés via CinetPay.
 * CinetPay RDC n'encaisse qu'en francs congolais : une commande en USD est convertie en CDF
 * au moment du paiement (CurrencyConverter).
 */
class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            ['ORANGE_MONEY', 'Orange Money', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF']],
            ['AIRTEL_MONEY', 'Airtel Money', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF']],
            ['MPESA', 'M-Pesa (Vodacom)', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF']],
            ['AFRICELL', 'Afrimoney (Africell)', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF']],
            ['VISA', 'Visa', PaymentMethod::CHANNEL_CARD, ['CDF']],
            ['MASTERCARD', 'Mastercard', PaymentMethod::CHANNEL_CARD, ['CDF']],
        ];

        foreach ($methods as $i => [$code, $name, $channel, $currencies]) {
            PaymentMethod::query()->updateOrCreate(['code' => $code], [
                'name' => $name,
                'provider' => 'cinetpay',
                'channel' => $channel,
                'currencies' => $currencies,
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }
    }
}
