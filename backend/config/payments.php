<?php

/*
| Commandes (M5) et paiements (M6).
| Les clés CinetPay ne sont jamais versionnées : elles viennent de l'environnement.
*/

return [

    // Adaptateur utilisé pour les nouveaux paiements : cinetpay | fake (développement et tests uniquement)
    'default' => env('PAYMENT_GATEWAY', 'fake'),

    'orders' => [
        // Durée de réservation des places d'une commande non payée
        'ttl_minutes' => (int) env('ORDER_TTL_MINUTES', 15),

        // Délai supplémentaire laissé à un paiement déjà lancé avant d'expirer la commande
        'payment_grace_minutes' => (int) env('ORDER_PAYMENT_GRACE_MINUTES', 10),

        // Anti-accaparement (M5)
        'max_tickets_per_order' => 10,
        'max_tickets_per_account_per_event' => 20,
    ],

    'polling' => [
        // Un paiement sans notification est revérifié après ce délai…
        'after_seconds' => 60,
        // … et abandonné (FAILED) au-delà
        'abandon_after_hours' => 24,
    ],

    // URL de notification serveur à serveur. Doit être publique (tunnel en développement).
    'notify_url' => env('PAYMENT_NOTIFY_URL'),

    // Page du frontend où l'agrégateur renvoie le client ; {order} est remplacé par l'uuid
    'return_url' => env('PAYMENT_RETURN_URL', rtrim((string) env('FRONTEND_URL', 'http://localhost'), '/').'/commandes/{order}?retour=1'),

    // Retour après le paiement d'un frais de formule (Premium, abonnement) ; {payment} est remplacé par l'uuid
    'charge_return_url' => env('PAYMENT_CHARGE_RETURN_URL', rtrim((string) env('FRONTEND_URL', 'http://localhost'), '/').'/organizer?paiement_frais={payment}'),

    // Conversion d'une commande en USD vers la devise débitée (CDF)
    'conversion' => [
        // Au-delà, le taux est jugé périmé : les paiements à convertir sont refusés jusqu'à sa mise à jour
        'max_rate_age_hours' => (int) env('EXCHANGE_RATE_MAX_AGE_HOURS', 48),
        // Arrondi au-dessus du montant converti, en unités mineures (CinetPay : multiple de 5 hors USD, à confirmer)
        'rounding' => ['CDF' => 500, 'USD' => 1],
        // Garde-fous sur la saisie d'un taux (CDF pour 1 USD)
        'bounds' => ['USD/CDF' => [500, 50_000]],
        // Écart au taux précédent au-delà duquel l'administrateur doit confirmer (erreur de frappe)
        'confirm_change_percent' => 10,
    ],

    'gateways' => [
        'cinetpay' => [
            'base_url' => env('CINETPAY_BASE_URL', 'https://api-checkout.cinetpay.com'),
            'api_key' => env('CINETPAY_API_KEY'),
            'site_id' => env('CINETPAY_SITE_ID'),
            'secret_key' => env('CINETPAY_SECRET_KEY'),
            'timeout' => 15,
            // Devises que l'agrégateur sait débiter : CinetPay RDC n'encaisse qu'en francs congolais
            'charge_currencies' => explode(',', (string) env('CINETPAY_CURRENCIES', 'CDF')),
        ],

        'fake' => [
            // Page du frontend simulant la page de paiement de l'agrégateur
            'checkout_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost'), '/').'/paiement/simulateur',
            // Se comporte comme CinetPay RDC par défaut, pour exercer la conversion en développement
            'charge_currencies' => explode(',', (string) env('FAKE_GATEWAY_CURRENCIES', 'CDF')),
        ],
    ],
];
