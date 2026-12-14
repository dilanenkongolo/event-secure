<?php

namespace App\Enums;

/**
 * VALID → USED (scan accepté, définitif) | CANCELLED (remboursement, réémission).
 */
enum TicketStatus: string
{
    case Valid = 'VALID';
    case Used = 'USED';
    case Cancelled = 'CANCELLED';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
