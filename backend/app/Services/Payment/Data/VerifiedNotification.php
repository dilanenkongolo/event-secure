<?php

namespace App\Services\Payment\Data;

final readonly class VerifiedNotification
{
    public function __construct(
        public bool $signatureValid,
        public ?string $transactionId,
    ) {}

    public static function invalid(?string $transactionId = null): self
    {
        return new self(false, $transactionId);
    }
}
