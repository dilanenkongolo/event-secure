<?php

return [
    // Fuseau des regroupements par jour (ventes quotidiennes) : heure de Kinshasa
    'timezone' => env('REPORTING_TIMEZONE', 'Africa/Kinshasa'),

    // Profondeur de la courbe des ventes du tableau de bord administrateur
    'admin_days' => 30,

    // Nombre d'événements dans le classement administrateur
    'top_events' => 10,
];
