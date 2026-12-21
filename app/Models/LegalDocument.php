<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalDocument extends Model
{
    public const TYPES = [
        'legal_notice',
        'privacy_policy',
        'terms_of_sale',
        'merchant_terms',
        'cookies_policy',
        'returns_policy',
        'delivery_policy',
        'payment_commissions',
    ];

    protected $fillable = [
        'document_type',
        'slug',
        'title',
        'created_by',
    ];

    public function versions(): HasMany
    {
        return $this->hasMany(LegalDocumentVersion::class)->orderByDesc('version_number');
    }

    public function publicVersions(): HasMany
    {
        return $this->hasMany(LegalDocumentVersion::class)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->whereNotNull('effective_at')
            ->where('effective_at', '<=', now())
            ->orderByDesc('effective_at')
            ->orderByDesc('version_number');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
