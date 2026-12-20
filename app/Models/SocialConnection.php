<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['provider', 'external_id', 'name', 'access_token', 'scopes', 'expires_at', 'status', 'last_error', 'connected_by'])]
#[Hidden(['access_token'])]
class SocialConnection extends Model
{
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'scopes' => 'array',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public static function active(string $provider): ?self
    {
        return self::query()->where('provider', $provider)->where('status', 'active')->first();
    }
}
