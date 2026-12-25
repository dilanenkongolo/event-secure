<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Frais dus par un organisateur : Premium (un événement) ou abonnement (un mois).
 * Le montant est figé à la création : un changement d'offre ne modifie pas un frais existant.
 */
#[Hidden(['id', 'organizer_id', 'plan_id', 'event_id', 'marked_paid_by'])]
class PlanCharge extends Model
{
    use HasUuids;

    public const KIND_PER_EVENT = 'PER_EVENT';

    public const KIND_MONTHLY = 'MONTHLY';

    public const PENDING = 'PENDING';

    public const PAID = 'PAID';

    public const CANCELLED = 'CANCELLED';

    protected $guarded = ['*'];

    protected $attributes = [
        'status' => self::PENDING,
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
            'amount' => 'integer',
            'currency' => Currency::class,
            'period_starts_at' => 'immutable_datetime',
            'period_ends_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<OrganizerProfile, $this> */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(OrganizerProfile::class, 'organizer_id');
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_paid_by');
    }

    /**
     * Mois d'abonnement payés couvrant l'instant présent.
     *
     * @param  Builder<PlanCharge>  $query
     */
    public function scopeActiveSubscription(Builder $query): void
    {
        $query->where('kind', self::KIND_MONTHLY)
            ->where('status', self::PAID)
            ->where('period_starts_at', '<=', now())
            ->where('period_ends_at', '>', now());
    }
}
