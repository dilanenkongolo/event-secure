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

    'gateways' => [
        'cinetpay' => [
            'base_url' => env('CINETPAY_BASE_URL', 'https://api-checkout.cinetpay.com'),
            'api_key' => env('CINETPAY_API_KEY'),
            'site_id' => env('CINETPAY_SITE_ID'),
            'secret_key' => env('CINETPAY_SECRET_KEY'),
            'timeout' => 15,
        ],

        'fake' => [
            // Page du frontend simulant la page de paiement de l'agrégateur
            'checkout_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost'), '/').'/paiement/simulateur',
        ],
    ],
];
