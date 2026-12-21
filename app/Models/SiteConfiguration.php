<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class SiteConfiguration extends Model
{
    protected $attributes = [
        'site_name' => 'Le Grand Marché',
        'maintenance_enabled' => false,
    ];

    protected $fillable = [
        'site_name',
        'description',
        'logo_path',
        'maintenance_enabled',
        'maintenance_message',
    ];

    protected function casts(): array
    {
        return [
            'maintenance_enabled' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            ['site_name' => 'Le Grand Marché']
        );
    }

    public function events(): HasMany
    {
        return $this->hasMany(SiteConfigurationEvent::class);
    }
}
