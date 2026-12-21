<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataSubjectRequest extends Model
{
    public const TYPES = [
        'access',
        'rectification',
        'erasure',
        'restriction',
        'objection',
        'portability',
        'other',
    ];

    public const STATUSES = [
        'pending',
        'under_review',
        'completed',
        'rejected',
    ];

    protected $fillable = [
        'user_id',
        'email',
        'request_type',
        'details',
        'status',
        'resolution_note',
        'resolved_by',
        'submitted_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'details' => 'encrypted',
            'resolution_note' => 'encrypted',
            'submitted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DataSubjectRequestEvent::class)->orderByDesc('created_at');
    }
}
