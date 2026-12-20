<?php

namespace App\Models;

use App\Services\PublicImageUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Boutique extends Model
{
    use HasFactory;

    public const OFFICIAL_CJ_KEY = 'official-cj-store';

    protected $fillable = [
        'user_id',
        'nom',
        'slug',
        'description',
        'logo',
        'email',
        'telephone',
        'address_line_1',
        'address_line_2',
        'address_postal_code',
        'address_city',
        'address_country',
        'address_public',
        'contact_title',
        'contact_instructions',
        'statut',
        'type_boutique',
        'categorie_boutique',
        'stripe_account_id',
        'stripe_charges_enabled',
        'stripe_payouts_enabled',
        'stripe_account_status',
        'legal_name',
        'legal_identifier',
        'vat_number',
        'tax_regime',
        'legal_notices',
    ];

    protected $hidden = [
        'legal_name',
        'legal_identifier',
        'vat_number',
        'tax_regime',
        'legal_notices',
    ];

    protected $casts = [
        'stripe_charges_enabled' => 'boolean',
        'stripe_payouts_enabled' => 'boolean',
        'stripe_payout_classified_at' => 'datetime',
        'address_public' => 'boolean',
    ];

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class);
    }

    public function scopeOfficialCj(Builder $query): Builder
    {
        return $query
            ->where('official_cj_key', self::OFFICIAL_CJ_KEY)
            ->whereNull('user_id')
            ->where('type_boutique', 'cj')
            ->where('stripe_payout_classification', 'official')
            ->whereNull('stripe_account_id');
    }

    public function isOfficialCj(): bool
    {
        return $this->official_cj_key === self::OFFICIAL_CJ_KEY
            && $this->user_id === null
            && $this->type_boutique === 'cj'
            && $this->stripe_payout_classification === 'official'
            && $this->stripe_account_id === null;
    }

    public function hasOfficialCjMarker(): bool
    {
        return $this->official_cj_key !== null;
    }

    public function officialCjClassificationEvents(): HasMany
    {
        return $this->hasMany(CjOfficialStoreClassificationEvent::class)
            ->latest('created_at');
    }

    public function getLogoUrlAttribute(): ?string
    {
        return is_string($this->logo)
            ? app(PublicImageUrl::class)->resolve($this->logo)
            : null;
    }

    public function lignesCommande(): HasMany
    {
        return $this->hasMany(LigneCommande::class);
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(PaiementBoutique::class);
    }

    public function stripePayoutClassifier(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'stripe_payout_classified_by'
        );
    }

    public function stripePayoutClassificationEvents(): HasMany
    {
        return $this->hasMany(StripePayoutClassificationEvent::class)
            ->latest('created_at');
    }

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function specialites(): BelongsToMany
    {
        return $this->belongsToMany(Categorie::class, 'boutique_specialites');
    }
}
