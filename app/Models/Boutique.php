<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Boutique extends Model
{
    use HasFactory;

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
        'address_public' => 'boolean',
    ];

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class);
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
