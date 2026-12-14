<?php

namespace App\Models;

use App\Enums\SigningKeyStatus;
use Illuminate\Database\Eloquent\Model;

class SigningKey extends Model
{
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SigningKeyStatus::class,
            'activated_at' => 'immutable_datetime',
            'retired_at' => 'immutable_datetime',
        ];
    }
}
