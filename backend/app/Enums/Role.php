<?php

namespace App\Enums;

/**
 * Rôles RBAC (spatie/laravel-permission, garde « web » utilisée par Sanctum en mode SPA).
 */
enum Role: string
{
    case Client = 'client';
    case Organizer = 'organizer';
    case Controller = 'controller';
    case Admin = 'admin';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
