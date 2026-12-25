<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tentative de paiement en ligne d'un frais de formule (Premium, mois d'abonnement).
 */
#[Hidden(['id', 'plan_charge_id', 'user_id', 'idempotency_key', 'transaction_id', 'exchange_rate_id'])]
class PlanChargePayment extends Model
{
    use HasUuids;

    /** Préfixe des identifiants de transaction : distingue les frais des commandes (EVS…). */
    public const TRANSACTION_PREFIX = 'EVF';

    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'INITIATED',
    ];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'currency' => Currency::class,
            'charge_amount' => 'integer',
            'charge_currency' => Currency::class,
            'exchange_rate_scaled' => 'integer',
            'paid_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PlanCharge, $this> */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(PlanCharge::class, 'plan_charge_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
