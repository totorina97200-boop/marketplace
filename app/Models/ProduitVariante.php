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
        'stock',
        'actif',
    ];

    protected $casts = [
        'prix' => 'decimal:2',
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
}
