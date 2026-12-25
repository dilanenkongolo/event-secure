<?php

namespace App\Models;

use App\Enums\OrganizerStatus;
use Database\Factories\OrganizerProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_name', 'legal_id', 'phone'])]
#[Hidden(['id', 'user_id', 'reviewed_by'])]
class OrganizerProfile extends Model
{
    /** @use HasFactory<OrganizerProfileFactory> */
    use HasFactory, HasUuids;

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
            'phone' => 'encrypted',
            'status' => OrganizerStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PlanCharge, $this> */
    public function planCharges(): HasMany
    {
        return $this->hasMany(PlanCharge::class, 'organizer_id');
    }

    /** Mois d'abonnement payé en cours, s'il y en a un. */
    public function activeSubscription(): ?PlanCharge
    {
        return $this->planCharges()->activeSubscription()->orderByDesc('period_ends_at')->first();
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'organizer_id');
    }
}
