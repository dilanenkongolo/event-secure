<?php

namespace App\Http\Requests\Organizer;

/**
 * Nettoyage commun des champs texte d'un événement (OWASP A03).
 * En V1 la description est du texte brut : toute balise HTML est retirée,
 * et React échappe l'affichage côté frontend.
 */
final class EventInput
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function sanitize(array $input): array
    {
        $clean = [];

        if (array_key_exists('title', $input) && is_string($input['title'])) {
            $clean['title'] = trim(strip_tags($input['title']));
        }

        if (array_key_exists('description', $input) && is_string($input['description'])) {
            $description = trim(strip_tags($input['description']));
            $clean['description'] = $description === '' ? null : $description;
        }

        return $clean;
    }
}
