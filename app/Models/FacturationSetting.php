<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacturationSetting extends Model
{
    protected $fillable = [
        'commercial_name',
        'legal_name',
        'professional_address',
        'legal_identifier',
        'vat_number',
        'tax_regime',
        'contact_email',
        'contact_phone',
        'legal_notices',
        'platform_fee_percent',
    ];

    protected function casts(): array
    {
        return ['platform_fee_percent' => 'decimal:2'];
    }

    public static function current(): self
    {
        return static::query()->findOrFail(1);
    }
}
