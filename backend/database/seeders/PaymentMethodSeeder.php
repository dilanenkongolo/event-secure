<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * Moyens de paiement proposés en RDC, encaissés via CinetPay.
 * Cartes : USD uniquement (à confirmer avec le contrat marchand).
 */
class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            ['ORANGE_MONEY', 'Orange Money', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF', 'USD']],
            ['AIRTEL_MONEY', 'Airtel Money', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF', 'USD']],
            ['MPESA', 'M-Pesa (Vodacom)', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF', 'USD']],
            ['AFRICELL', 'Afrimoney (Africell)', PaymentMethod::CHANNEL_MOBILE_MONEY, ['CDF', 'USD']],
            ['VISA', 'Visa', PaymentMethod::CHANNEL_CARD, ['USD']],
            ['MASTERCARD', 'Mastercard', PaymentMethod::CHANNEL_CARD, ['USD']],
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
