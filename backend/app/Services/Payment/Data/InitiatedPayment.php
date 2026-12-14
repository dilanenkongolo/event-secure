<?php

namespace App\Services\Payment\Data;

final readonly class InitiatedPayment
{
    public function __construct(
        public string $paymentUrl,
    ) {}
}
