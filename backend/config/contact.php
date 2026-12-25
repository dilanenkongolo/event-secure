<?php

return [
    // Numéro WhatsApp de l'équipe commerciale : local (0971428243) ou international (243971428243).
    // Vide : le bouton WhatsApp n'est pas affiché.
    'whatsapp_number' => env('CONTACT_WHATSAPP_NUMBER'),

    // Indicatif pays ajouté aux numéros locaux (commençant par 0) pour le lien wa.me
    'country_code' => env('CONTACT_COUNTRY_CODE', '243'),

    // Adresse e-mail publique du projet (bouton « Écrire un e-mail »). Vide : bouton masqué.
    'email' => env('CONTACT_EMAIL'),
];
