<?php

namespace App\Services\Payment\Data;

use App\Enums\PaymentStatus;

/**
 * État d'une transaction tel que rapporté par l'agrégateur, déjà converti :
 * montant en unités mineures, issue réduite à SUCCEEDED / FAILED / PENDING.
 */
final readonly class GatewayStatus
{
    public function __construct(
        public PaymentStatus $outcome,
        public string $rawStatus,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $payerPhone = null,
        public ?string $operatorReference = null,
    ) {}

    public static function pending(string $rawStatus): self
    {
        return new self(PaymentStatus::Pending, $rawStatus);
    }
}
