<?php

namespace App\Models;

use App\Enums\Currency;
use Database\Factories\TicketTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Les compteurs quantity_sold et quantity_reserved ne sont jamais remplis en masse :
 * ils ne changent que par les services de commande, sous verrou de ligne.
 */
#[Fillable(['name', 'description', 'price', 'currency', 'quantity_total', 'max_per_order', 'sale_starts_at', 'sale_ends_at'])]
#[Hidden(['id', 'event_id'])]
class TicketType extends Model
{
    /** @use HasFactory<TicketTypeFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $attributes = [
        'quantity_sold' => 0,
        'quantity_reserved' => 0,
        'max_per_order' => 10,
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
            'price' => 'integer',
            'currency' => Currency::class,
            'quantity_total' => 'integer',
            'quantity_sold' => 'integer',
            'quantity_reserved' => 'integer',
            'max_per_order' => 'integer',
            'sale_starts_at' => 'immutable_datetime',
            'sale_ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Stock disponible = total − vendus − réservés.
     */
    public function available(): int
    {
        return max(0, $this->quantity_total - $this->quantity_sold - $this->quantity_reserved);
    }

    public function hasSales(): bool
    {
        return $this->quantity_sold > 0 || $this->quantity_reserved > 0;
    }

    public function isOnSale(): bool
    {
        $now = now();

        return ($this->sale_starts_at === null || $this->sale_starts_at->lte($now))
            && ($this->sale_ends_at === null || $this->sale_ends_at->gt($now))
            && $this->available() > 0;
    }
}
