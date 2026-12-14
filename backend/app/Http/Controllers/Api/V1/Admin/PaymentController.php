<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\Payment\PaymentService;

/**
 * Remboursement : réservé aux administrateurs (rôle admin + MFA, voir routes/api.php).
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function refund(Payment $payment): PaymentResource
    {
        return PaymentResource::make($this->payments->refund($payment));
    }
}
