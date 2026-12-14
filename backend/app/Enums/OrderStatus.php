<?php

namespace App\Enums;

/**
 * Machine à états d'une commande (M5) :
 * PENDING → PAID | EXPIRED | CANCELLED ; PAID → REFUNDED.
 * Une commande expirée ou annulée peut encore passer PAID si un paiement
 * arrive en retard et que les places sont toujours disponibles.
 */
enum OrderStatus: string
{
    case Pending = 'PENDING';
    case Paid = 'PAID';
    case Expired = 'EXPIRED';
    case Cancelled = 'CANCELLED';
    case Refunded = 'REFUNDED';

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, match ($this) {
            self::Pending => [self::Paid, self::Expired, self::Cancelled],
            self::Expired, self::Cancelled => [self::Paid],
            self::Paid => [self::Refunded],
            self::Refunded => [],
        }, true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
