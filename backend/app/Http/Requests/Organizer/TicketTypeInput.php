<?php

namespace App\Http\Requests\Organizer;

final class TicketTypeInput
{
    /** 1 000 000 000 000 unités mineures : borne large mais finie (pas de dépassement bigint). */
    public const MAX_PRICE = 1_000_000_000_000;

    public const MAX_QUANTITY = 1_000_000;

    /** Plafond par commande (anti-accaparement, M5). */
    public const MAX_PER_ORDER = 20;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function sanitize(array $input): array
    {
        $clean = [];

        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $value = trim(strip_tags($input[$field]));
                $clean[$field] = $value === '' && $field === 'description' ? null : $value;
            }
        }

        if (array_key_exists('currency', $input) && is_string($input['currency'])) {
            $clean['currency'] = strtoupper(trim($input['currency']));
        }

        return $clean;
    }
}
