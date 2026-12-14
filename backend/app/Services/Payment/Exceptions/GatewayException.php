<?php

namespace App\Services\Payment\Exceptions;

use RuntimeException;

/**
 * Erreur de l'agrégateur (réseau, réponse inattendue, opération non supportée).
 * Le message est destiné aux journaux, pas au client.
 */
class GatewayException extends RuntimeException {}
