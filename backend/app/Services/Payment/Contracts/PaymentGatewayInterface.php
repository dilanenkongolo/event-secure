<?php

namespace App\Services\Payment\Contracts;

use App\Models\Payment;
use App\Services\Payment\Data\CheckoutRequest;
use App\Services\Payment\Data\GatewayStatus;
use App\Services\Payment\Data\InitiatedPayment;
use App\Services\Payment\Data\VerifiedNotification;
use App\Services\Payment\Exceptions\GatewayException;
use Illuminate\Http\Request;

/**
 * Contrat commun à toutes les passerelles (CinetPay, passerelle factice des tests).
 * Le reste de l'application ne connaît jamais l'API d'un agrégateur.
 */
interface PaymentGatewayInterface
{
    public function name(): string;

    /**
     * Crée la transaction chez l'agrégateur et renvoie l'URL de paiement.
     *
     * @throws GatewayException
     */
    public function initiate(CheckoutRequest $request): InitiatedPayment;

    /**
     * Authentifie une notification entrante. Ne dit jamais si le paiement a réussi :
     * seul fetchStatus() fait foi.
     */
    public function verifyNotification(Request $request): VerifiedNotification;

    /**
     * Interroge l'agrégateur, serveur à serveur, sur l'état réel de la transaction.
     *
     * @throws GatewayException
     */
    public function fetchStatus(string $transactionId): GatewayStatus;

    /**
     * Rembourse un paiement encaissé.
     *
     * @throws GatewayException si la passerelle ne permet pas le remboursement par API
     */
    public function refund(Payment $payment): void;
}
