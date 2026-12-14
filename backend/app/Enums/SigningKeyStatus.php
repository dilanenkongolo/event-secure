<?php

namespace App\Enums;

/**
 * ACTIVE : signe les nouveaux billets (une seule à la fois).
 * RETIRED : ne signe plus, mais les billets déjà émis restent vérifiables.
 * REVOKED : compromise, tous les billets qu'elle a signés sont refusés.
 */
enum SigningKeyStatus: string
{
    case Active = 'ACTIVE';
    case Retired = 'RETIRED';
    case Revoked = 'REVOKED';
}
