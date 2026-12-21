<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CookieConsent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'consent_id',
        'user_id',
        'decision',
        'preferences',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'preferences' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
