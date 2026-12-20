<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CjApiCredential extends Model
{
    protected $fillable = [
        'id',
        'access_token',
        'access_token_expires_at',
        'refresh_token',
        'refresh_token_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'refresh_token' => 'encrypted',
            'refresh_token_expires_at' => 'datetime',
        ];
    }
}
