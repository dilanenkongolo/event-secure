<?php

/*
| Émission des billets (M7).
*/

return [

    // Répertoire des clés privées Ed25519, hors base et hors dépôt (un fichier par kid, droits 0600).
    // En production : volume protégé ou coffre monté en lecture seule.
    'keys_path' => env('TICKET_KEYS_PATH', storage_path('app/keys')),

    // Hors production, une clé est créée automatiquement si aucune n'est active
    'auto_generate_key' => env('TICKET_AUTO_GENERATE_KEY', env('APP_ENV') !== 'production'),

    // Disque privé où sont gardés les jetons chiffrés et les PDF (jamais servi publiquement)
    'disk' => 'local',

    // Lien « Voir mes billets » des e-mails
    'frontend_url' => env('FRONTEND_URL', 'http://localhost'),

    // Validité des liens de téléchargement du PDF
    'download_ttl_minutes' => 5,
];
