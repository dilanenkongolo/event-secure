<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Billet nominatif. Le jeton du QR n'est pas en base : seule l'empreinte de son nonce y est.
 * Créé et modifié uniquement par TicketIssuer (et, en M8, par la validation au scan).
 */
#[Hidden(['id', 'order_id', 'order_item_id', 'event_id', 'token_hash', 'replaced_by_id'])]
class Ticket extends Model
{
    protected $guarded = ['*'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'issued_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withTrashed();
    }

    /** @return BelongsTo<SigningKey, $this> */
    public function signingKey(): BelongsTo
    {
        return $this->belongsTo(SigningKey::class, 'signing_kid', 'kid');
    }
}
