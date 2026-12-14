<?php

namespace App\Enums;

/**
 * Devises acceptées. Les montants sont stockés en entiers, en unités mineures.
 */
enum Currency: string
{
    case CDF = 'CDF';
    case USD = 'USD';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
