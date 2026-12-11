<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Facture extends Model
{
    protected $fillable = [
        'commande_id',
        'boutique_id',
        'numero',
        'sequence_year',
        'status',
        'seller_snapshot',
        'customer_snapshot',
        'line_items',
        'items_subtotal',
        'delivery_fee',
        'total',
        'currency',
        'paid_at',
        'issued_at',
        'storage_path',
    ];

    protected function casts(): array
    {
        return [
            'seller_snapshot' => 'array',
            'customer_snapshot' => 'array',
            'line_items' => 'array',
            'items_subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
            'issued_at' => 'datetime',
        ];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class);
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CommandeDocument::class);
    }
}
