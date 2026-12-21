<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class ProduitVariante extends Model
{
    protected $fillable = [
        'produit_id',
        'nom',
        'sku',
        'prix',
        'prix_promotionnel',
        'options',
        'supplier_variant_id',
        'supplier_cost',
        'supplier_cost_currency',
        'stock',
        'actif',
    ];

    protected $casts = [
        'prix' => 'decimal:2',
        'prix_promotionnel' => 'decimal:2',
        'supplier_cost' => 'decimal:2',
        'options' => 'array',
        'stock' => 'integer',
        'actif' => 'boolean',
    ];

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }

    public function lignesCommande(): HasMany
    {
        return $this->hasMany(LigneCommande::class, 'produit_variante_id');
    }

    public function effectivePriceCents(?float $fallbackPrice = null): int
    {
        $price = $this->prix_promotionnel !== null
            && (int) round((float) $this->prix_promotionnel * 100) < (int) round((float) ($this->prix ?? $fallbackPrice ?? 0) * 100)
            ? $this->prix_promotionnel
            : ($this->prix ?? $fallbackPrice);

        return (int) round((float) $price * 100);
    }
}
