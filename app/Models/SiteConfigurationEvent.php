<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteConfigurationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'site_configuration_id',
        'actor_id',
        'changed_fields',
        'snapshot',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_fields' => 'array',
            'snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function configuration(): BelongsTo
    {
        return $this->belongsTo(SiteConfiguration::class, 'site_configuration_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
