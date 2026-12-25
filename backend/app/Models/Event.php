<?php

namespace App\Models;

use App\Enums\EventStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['venue_id', 'category_id', 'title', 'description', 'starts_at', 'ends_at', 'doors_open_at'])]
#[Hidden(['id', 'organizer_id', 'venue_id', 'category_id', 'plan_id'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $attributes = [
        'status' => 'DRAFT',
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
            'status' => EventStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'doors_open_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'commission_bps' => 'integer',
            'featured_until' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<OrganizerProfile, $this> */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(OrganizerProfile::class, 'organizer_id');
    }

    /** @return BelongsTo<Venue, $this> */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /** @return BelongsTo<EventCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'category_id');
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Frais Premium en cours (en attente ou payé) de l'événement.
     *
     * @return HasOne<PlanCharge, $this>
     */
    public function planCharge(): HasOne
    {
        return $this->hasOne(PlanCharge::class)->where('status', '<>', PlanCharge::CANCELLED);
    }

    /** @return HasMany<TicketType, $this> */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    /**
     * Événements visibles dans le catalogue public.
     *
     * @param  Builder<Event>  $query
     */
    public function scopePubliclyVisible(Builder $query): void
    {
        $query->where('status', EventStatus::Published);
    }

    /**
     * La billetterie reste ouverte jusqu'à la fin de l'événement (achat sur place possible).
     */
    public function salesOpen(): bool
    {
        return $this->status === EventStatus::Published && $this->ends_at->isFuture();
    }

    /**
     * Phase affichée : UPCOMING (à venir), ONGOING (en cours), ENDED (terminé), CANCELLED.
     * Calculée sur les dates : elle change à l'heure exacte, sans attendre events:mark-ended.
     */
    public function phase(): string
    {
        return match (true) {
            $this->status === EventStatus::Cancelled => 'CANCELLED',
            $this->status === EventStatus::Ended || $this->ends_at->isPast() => 'ENDED',
            $this->starts_at->isPast() => 'ONGOING',
            default => 'UPCOMING',
        };
    }

    /** « À la une » : mis en avant sur l'accueil jusqu'à featured_until (Premium, Abonnement). */
    public function isFeatured(): bool
    {
        return $this->featured_until !== null
            && $this->featured_until->isFuture()
            && $this->status === EventStatus::Published;
    }

    /**
     * @param  Builder<Event>  $query
     */
    public function scopeFeatured(Builder $query): void
    {
        $query->where('featured_until', '>', now());
    }

    public function isOwnedBy(User $user): bool
    {
        return $user->organizerProfile !== null
            && $this->organizer_id === $user->organizerProfile->id;
    }

    /**
     * Au moins une place vendue ou réservée : les dates et prix deviennent figés.
     */
    public function hasSales(): bool
    {
        return $this->ticketTypes()
            ->where(fn (Builder $q) => $q->where('quantity_sold', '>', 0)->orWhere('quantity_reserved', '>', 0))
            ->exists();
    }
}
