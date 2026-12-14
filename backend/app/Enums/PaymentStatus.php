<?php

namespace App\Enums;

/**
 * INITIATED → PENDING → SUCCEEDED | FAILED | DISPUTED ; SUCCEEDED → REFUNDED.
 * Les états finaux ne sont jamais modifiés par une notification : un rejeu n'a aucun effet.
 */
enum PaymentStatus: string
{
    case Initiated = 'INITIATED';
    case Pending = 'PENDING';
    case Succeeded = 'SUCCEEDED';
    case Failed = 'FAILED';
    case Disputed = 'DISPUTED';
    case Refunded = 'REFUNDED';

    public function isFinal(): bool
    {
        return ! in_array($this, [self::Initiated, self::Pending], true);
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, match ($this) {
            self::Initiated => [self::Pending, self::Succeeded, self::Failed, self::Disputed],
            self::Pending => [self::Pending, self::Succeeded, self::Failed, self::Disputed],
            self::Succeeded => [self::Refunded],
            self::Failed, self::Disputed, self::Refunded => [],
        }, true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
