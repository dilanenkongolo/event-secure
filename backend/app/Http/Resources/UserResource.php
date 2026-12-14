<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'status' => $this->status->value,
            'mfa_enabled' => $this->mfa_enabled,
            'roles' => $this->getRoleNames()->values(),
            'organizer' => $this->whenLoaded('organizerProfile', fn () => $this->organizerProfile ? [
                'uuid' => $this->organizerProfile->uuid,
                'company_name' => $this->organizerProfile->company_name,
                'status' => $this->organizerProfile->status->value,
            ] : null),
        ];
    }
}
