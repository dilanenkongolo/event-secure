<?php

namespace App\Services\Payment\Data;

use App\Enums\Currency;

/**
 * Ce que l'agrégateur doit encaisser, indépendamment de ce qui est payé
 * (commande de billets, frais Premium, mois d'abonnement).
 */
final readonly class CheckoutRequest
{
    public function __construct(
        public string $transactionId,
        /** Montant en unités mineures, dans la devise débitée. */
        public int $amount,
        public Currency $currency,
        public string $description,
        /** Page du frontend où le client revient après le paiement. */
        public string $returnUrl,
        /** Canal CinetPay (MOBILE_MONEY, CREDIT_CARD). */
        public string $channel,
        public string $reference,
        public string $customerId,
        public string $customerName,
        public string $customerEmail,
        public ?string $customerPhone,
    ) {}
}
