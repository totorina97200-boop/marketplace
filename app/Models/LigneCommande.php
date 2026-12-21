<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LigneCommande extends Model
{
    use HasFactory;

    protected $fillable = [
        'commande_id',
        'produit_id',
        'produit_variante_id',
        'boutique_id',
        'quantite',
        'prix_unitaire',
        'nom_produit_snapshot',
        'nom_variante_snapshot',
        'sku_variante_snapshot',
        'options_snapshot',
        'personnalisation_snapshot',
    ];

    protected $casts = [
        'prix_unitaire' => 'decimal:2',
        'options_snapshot' => 'array',
        'stock_restored_quantity' => 'integer',
    ];

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    public function variante(): BelongsTo
    {
        return $this->belongsTo(ProduitVariante::class, 'produit_variante_id');
    }

    public function designation(): string
    {
        $productName = $this->nom_produit_snapshot
            ?: $this->produit?->nom
            ?: 'Produit indisponible';

        $designation = $this->nom_variante_snapshot
            ? $productName.' — '.$this->nom_variante_snapshot
            : $productName;
        $options = collect($this->options_snapshot ?? [])
            ->filter(fn ($value): bool => is_scalar($value) && trim((string) $value) !== '')
            ->map(fn ($value, $key): string => ucfirst((string) $key).': '.(string) $value)
            ->implode(', ');

        if ($options !== '') {
            $designation .= ' ['.$options.']';
        }

        if (filled($this->personnalisation_snapshot)) {
            $designation .= ' — Personnalisation : '.$this->personnalisation_snapshot;
        }

        return $designation;
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function deliveryPackages(): HasMany
    {
        return $this->hasMany(DeliveryPackageLine::class, 'ligne_commande_id');
    }

    public function cjSupplierOrderApproval(): HasOne
    {
        return $this->hasOne(CjSupplierOrderApproval::class);
    }

    public function refundStockAllocations(): HasMany
    {
        return $this->hasMany(StripeRefundStockAllocation::class, 'ligne_commande_id');
    }
}