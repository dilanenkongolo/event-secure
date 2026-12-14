<?php

namespace App\Enums;

/**
 * Verdict d'un scan à l'entrée (M8).
 */
enum ScanResult: string
{
    /** Signature valide, billet VALID, bon événement, agent affecté : entrée autorisée. */
    case Accepted = 'ACCEPTED';

    /** Billet déjà passé : heure, porte et agent du premier passage sont affichés. */
    case AlreadyUsed = 'ALREADY_USED';

    /** Format, signature ou clé inconnue : faux billet ou QR abîmé. */
    case Invalid = 'INVALID';

    /** Billet authentique, mais d'un autre événement. */
    case WrongEvent = 'WRONG_EVENT';

    /** Billet annulé ou remboursé. */
    case Cancelled = 'CANCELLED';

    /** L'agent n'est pas affecté à cet événement. */
    case NotAssigned = 'NOT_ASSIGNED';
}
