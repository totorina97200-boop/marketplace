<?php
namespace App\Models;

use App\Services\PublicImageUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produit extends Model
{
    use HasFactory;

    public const ORIGINE_CJ = 'cj';

    protected $fillable = [
        'boutique_id',
        'categorie_id',
        'nom',
        'slug',
        'description',
        'description_courte',
        'prix',
        'prix_promotionnel',
        'stock',
        'image',
        'sku_public',
        'option_groups',
        'personnalisation_active',
        'variante_publique',
        'couleur_publique',
        'taille_publique',
        'images_publiques',
        'specifications',
        'mis_en_avant',
        'seo_title',
        'seo_description',
        'actif',
        'express_enabled',
        'preparation_delay',
        'preparation_hours',
        'weight_grams',
        'length_cm',
        'width_cm',
        'height_cm',
    ];

    protected $casts = [
        'prix' => 'decimal:2',
        'prix_promotionnel' => 'decimal:2',
        'cj_supplier_price_usd' => 'decimal:2',
        'cj_supplier_price_usd_previous' => 'decimal:2',
        'cj_supplier_price_synced_at' => 'datetime',
        'cj_supplier_price_increased' => 'boolean',
        'cj_images' => 'array',
        'cj_inventories' => 'array',
        'cj_free_shipping' => 'boolean',
        'cj_supplier_snapshot' => 'array',
        'cj_stock' => 'integer',
        'images_publiques' => 'array',
        'specifications' => 'array',
        'option_groups' => 'array',
        'personnalisation_active' => 'boolean',
        'mis_en_avant' => 'boolean',
        'actif' => 'boolean',
        'express_enabled' => 'boolean',
        'preparation_hours' => 'integer',
        'weight_grams' => 'integer',
        'length_cm' => 'decimal:2',
        'width_cm' => 'decimal:2',
        'height_cm' => 'decimal:2',
    ];

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class);
    }

    public function lignesCommande(): HasMany
    {
        return $this->hasMany(LigneCommande::class);
    }

    public function variantes(): HasMany
    {
        return $this->hasMany(ProduitVariante::class, 'produit_id');
    }

    public function variantesActives(): HasMany
    {
        return $this->variantes()->where('actif', true)->orderBy('id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(CjProductSyncLog::class);
    }

    public function scopeCjCatalogManaged(Builder $query): Builder
    {
        return $query
            ->cjPlatformProducts()
            ->whereNotNull('cj_product_id')
            ->whereNotNull('cj_variant_id');
    }

    public function scopeCjPlatformProducts(Builder $query): Builder
    {
        return $query
            ->where('origine', self::ORIGINE_CJ)
            ->whereNotNull('cj_product_id')
            ->whereNotNull('cj_variant_id')
            ->whereHas('boutique', fn (Builder $boutiqueQuery) => $boutiqueQuery->officialCj());
    }

    public function scopePubliclyAvailable(Builder $query): Builder
    {
        return $query
            ->where('actif', true)
            ->where(function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->where(function (Builder $query): void {
                        $query->whereNull('origine')
                            ->orWhere('origine', '!=', self::ORIGINE_CJ);
                    })->whereNull('cj_product_id')
                        ->whereNull('cj_variant_id');
                })->orWhere(function (Builder $query): void {
                    $query->where('origine', self::ORIGINE_CJ)
                        ->whereNotNull('cj_product_id')
                        ->whereNotNull('cj_variant_id')
                        ->whereHas('boutique', fn (Builder $boutiqueQuery) => $boutiqueQuery
                            ->officialCj()
                            ->where('statut', 'active'));
                });
            });
    }

    public function isCjProduct(): bool
    {
        return $this->origine === self::ORIGINE_CJ
            || $this->cj_product_id !== null
            || $this->cj_variant_id !== null;
    }

    public function hasUnmappedCjVariants(): bool
    {
        if (! $this->isCjProduct()) {
            return false;
        }

        return $this->relationLoaded('variantes')
            ? $this->getRelation('variantes')->isNotEmpty()
            : $this->variantes()->exists();
    }

    public function isCjCatalogManaged(): bool
    {
        $boutique = $this->relationLoaded('boutique')
            ? $this->getRelation('boutique')
            : $this->boutique()->first();

        return $this->origine === self::ORIGINE_CJ
            && is_string($this->cj_product_id)
            && $this->cj_product_id !== ''
            && is_string($this->cj_variant_id)
            && $this->cj_variant_id !== ''
            && $boutique instanceof Boutique
            && $boutique->isOfficialCj();
    }

    public function isPubliclyAvailable(): bool
    {
        if (! $this->actif) {
            return false;
        }

        if (! $this->isCjProduct()) {
            return true;
        }

        $boutique = $this->relationLoaded('boutique')
            ? $this->getRelation('boutique')
            : $this->boutique()->first();

        return $this->isCjCatalogManaged()
            && $boutique instanceof Boutique
            && $boutique->statut === 'active';
    }

    public function hasActiveVariants(): bool
    {
        return $this->relationLoaded('variantesActives')
            ? $this->variantesActives->isNotEmpty()
            : $this->variantesActives()->exists();
    }

    public function availableStock(): int
    {
        if ($this->isCjProduct()) {
            if ($this->hasUnmappedCjVariants() || $this->cj_stock === null) {
                return 0;
            }

            return min((int) $this->stock, (int) $this->cj_stock);
        }

        if (! $this->hasActiveVariants()) {
            return (int) $this->stock;
        }

        return (int) $this->variantesActives->sum('stock');
    }

    public function getStockDisponibleAttribute(): int
    {
        return $this->availableStock();
    }

    public function startingPrice(): float
    {
        if (! $this->hasActiveVariants()) {
            return (float) $this->prix_actuel;
        }

        $pricesInCents = $this->variantesActives
            ->map(fn (ProduitVariante $variant): int => $variant->effectivePriceCents((float) $this->prix_actuel));

        return ($pricesInCents->min() ?? (int) round((float) $this->prix_actuel * 100)) / 100;
    }

    public function getPrixActuelAttribute(): string
    {
        if (
            $this->prix_promotionnel !== null &&
            (int) round((float) $this->prix_promotionnel * 100) < (int) round((float) $this->prix * 100)
        ) {
            return $this->prix_promotionnel;
        }

        return $this->prix;
    }

    public function getEstEnPromotionAttribute(): bool
    {
        return $this->prix_promotionnel !== null
            && (int) round((float) $this->prix_promotionnel * 100) < (int) round((float) $this->prix * 100);
    }

    /**
     * @return list<string>
     */
    public function getImagesPubliquesUrlsAttribute(): array
    {
        $images = is_array($this->images_publiques) && $this->images_publiques !== []
            ? $this->images_publiques
            : [$this->image];
        $resolver = app(PublicImageUrl::class);

        return array_values(array_filter(array_map(
            fn ($image): ?string => is_string($image)
                ? $resolver->resolve($image, $this->isCjProduct())
                : null,
            $images
        )));
    }

    public function getImageUrlAttribute(): ?string
    {
        return is_string($this->image)
            ? app(PublicImageUrl::class)->resolve($this->image, $this->isCjProduct())
            : null;
    }

    public function avis(): HasMany
    {
        return $this->hasMany(Avis::class);
    }

    public function avisValides(): HasMany
    {
        return $this->hasMany(Avis::class)->where('valide', true);
    }

    public function favoris(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favoris', 'produit_id', 'user_id')
            ->withTimestamps();
    }
}
