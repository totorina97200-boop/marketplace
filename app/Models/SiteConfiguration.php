<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiteConfiguration extends Model
{
    public const LEGAL_PROFILE_FIELDS = [
        'legal_entity_name',
        'legal_entity_address',
        'legal_registration_number',
        'legal_tax_identifier',
        'legal_mediator_name',
        'legal_mediator_contact',
        'legal_hosting_provider',
        'legal_hosting_contact',
    ];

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
        ...self::LEGAL_PROFILE_FIELDS,
        'legal_profile_verified_at',
        'legal_profile_verified_by',
    ];

    protected function casts(): array
    {
        return [
            'maintenance_enabled' => 'boolean',
            ...array_fill_keys(self::LEGAL_PROFILE_FIELDS, 'encrypted'),
            'legal_profile_verified_at' => 'immutable_datetime',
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

    public function legalProfileVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'legal_profile_verified_by');
    }
}
