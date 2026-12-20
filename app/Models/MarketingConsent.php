<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingConsent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'granted',
        'source',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
