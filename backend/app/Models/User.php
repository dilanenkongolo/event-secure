<?php

namespace App\Models;

use App\Enums\OrganizerStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['id', 'password', 'remember_token', 'mfa_secret', 'mfa_last_timestep'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable;

    protected $attributes = [
        'status' => 'ACTIVE',
        'mfa_enabled' => false,
    ];

    /**
     * Seule la colonne publique « uuid » est générée : la clé interne reste un bigint.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'phone' => 'encrypted',
            'mfa_secret' => 'encrypted',
            'mfa_enabled' => 'boolean',
            'mfa_confirmed_at' => 'datetime',
            'mfa_last_timestep' => 'integer',
            'status' => UserStatus::class,
        ];
    }

    /** @return HasOne<OrganizerProfile, $this> */
    public function organizerProfile(): HasOne
    {
        return $this->hasOne(OrganizerProfile::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * MFA obligatoire pour les rôles à privilèges (dossier d'architecture, M1) :
     * organisateur, agent de contrôle, administrateur.
     */
    public function requiresMfa(): bool
    {
        return $this->hasAnyRole([Role::Organizer->value, Role::Controller->value, Role::Admin->value]);
    }

    /**
     * Organisateur validé par un administrateur : seul cas où il peut créer des événements.
     */
    public function isApprovedOrganizer(): bool
    {
        return $this->hasRole(Role::Organizer->value)
            && $this->organizerProfile?->status === OrganizerStatus::Approved;
    }
}
