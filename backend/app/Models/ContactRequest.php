<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande de contrat sur mesure ou demande spéciale d'un organisateur.
 */
#[Hidden(['id', 'user_id', 'ip'])]
class ContactRequest extends Model
{
    use HasUuids;

    public const TOPICS = [
        'CUSTOM_CONTRACT' => 'Contrat sur mesure',
        'HIGH_VOLUME' => 'Grand événement (gros volume)',
        'SPONSORSHIP' => 'Partenariat ou sponsoring',
        'OTHER' => 'Autre demande',
    ];

    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'NEW',
    ];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'expected_tickets' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topicLabel(): string
    {
        return self::TOPICS[$this->topic] ?? $this->topic;
    }
}
