<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Affectation d'un agent de contrôle à un événement (table event_controllers).
 */
#[Hidden(['id', 'event_id', 'user_id', 'assigned_by'])]
class ControllerAssignment extends Model
{
    protected $table = 'event_controllers';

    protected $guarded = ['*'];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
