<?php

/*
| Contrôle d'accès (M8).
*/

return [

    // Fenêtre de scan : de l'ouverture des portes à la fin de l'événement.
    // Sans heure d'ouverture des portes, le contrôle ouvre ce nombre de minutes avant le début.
    'opens_before_minutes' => 180,

    // Après la fin officielle (retardataires, prolongations)
    'closes_after_minutes' => 60,

    // Alerte organisateur : N scans INVALID d'un même agent sur la fenêtre glissante
    'invalid_alert_threshold' => 5,
    'invalid_alert_window_minutes' => 5,
];
