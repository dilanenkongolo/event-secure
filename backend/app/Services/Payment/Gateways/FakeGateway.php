<?php

namespace App\Services\Payment\Gateways;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PlanChargePayment;
use App\Services\Payment\Contracts\PaymentGatewayInterface;
use App\Services\Payment\Data\CheckoutRequest;
use App\Services\Payment\Data\GatewayStatus;
use App\Services\Payment\Data\InitiatedPayment;
use App\Services\Payment\Data\VerifiedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Passerelle factice pour le développement et les tests. Refusée en production (GatewayRegistry).
 * Elle se comporte comme un agrégateur : URL de paiement, notification signée,
 * et état consultable « serveur à serveur » (ici, dans le cache).
 */
class FakeGateway implements PaymentGatewayInterface
{
    private const CACHE_PREFIX = 'fake-gateway:';

    public function __construct(private readonly string $checkoutUrl) {}

    public function name(): string
    {
        return 'fake';
    }

    public function initiate(CheckoutRequest $request): InitiatedPayment
    {
        return new InitiatedPayment($this->checkoutUrl.'?transaction='.urlencode($request->transactionId));
    }

    public function verifyNotification(Request $request): VerifiedNotification
    {
        $transactionId = $request->input('transaction_id');
        $transactionId = is_string($transactionId) && $transactionId !== '' ? $transactionId : null;
        $signature = $request->header('X-Fake-Signature');

        if ($transactionId === null || ! is_string($signature)) {
            return VerifiedNotification::invalid($transactionId);
        }

        return new VerifiedNotification(hash_equals(self::sign($transactionId), $signature), $transactionId);
    }

    public function fetchStatus(string $transactionId): GatewayStatus
    {
        /** @var array{status: string, amount: int, currency: string}|null $state */
        $state = Cache::get(self::CACHE_PREFIX.$transactionId);

        return match ($state['status'] ?? null) {
            'ACCEPTED' => new GatewayStatus(
                outcome: PaymentStatus::Succeeded,
                rawStatus: 'ACCEPTED',
                amount: $state['amount'],
                currency: $state['currency'],
                payerPhone: '+243990000000',
                operatorReference: 'FAKE-'.substr($transactionId, -8),
            ),
            'REFUSED' => new GatewayStatus(PaymentStatus::Failed, 'REFUSED'),
            default => GatewayStatus::pending('WAITING_FOR_CUSTOMER'),
        };
    }

    public function refund(Payment $payment): void
    {
        Cache::put(self::CACHE_PREFIX.$payment->transaction_id.':refunded', true, now()->addDay());
    }

    /**
     * Simule la décision du client sur la page de paiement.
     * Montant et devise modifiables pour tester les litiges.
     */
    public function simulate(Payment|PlanChargePayment $payment, bool $accepted, ?int $amount = null, ?string $currency = null): void
    {
        Cache::put(self::CACHE_PREFIX.$payment->transaction_id, [
            'status' => $accepted ? 'ACCEPTED' : 'REFUSED',
            'amount' => $amount ?? $payment->amount,
            'currency' => $currency ?? $payment->currency->value,
        ], now()->addDay());
    }

    public static function sign(string $transactionId): string
    {
        return hash_hmac('sha256', $transactionId, 'fake-gateway|'.config('app.key'));
    }
}
