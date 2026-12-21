<?php

namespace App\Models;

use App\Models\Boutique;
use App\Models\Commande;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaiementBoutique extends Model
{
    use HasFactory;

    protected $table = 'paiements_boutiques';

    protected $fillable = [
        'commande_id',
        'boutique_id',
        'montant_brut',
        'commission_plateforme',
        'montant_net',
        'statut_paiement',
        'stripe_transfer_id',
        'stripe_transfer_status',
        'stripe_transfer_error',
        'stripe_transfer_amount_cents',
        'stripe_transfer_reversed_cents',
    ];

    protected $casts = [
        'montant_brut' => 'decimal:2',
        'commission_plateforme' => 'decimal:2',
        'montant_net' => 'decimal:2',
        'stripe_transfer_amount_cents' => 'integer',
        'stripe_transfer_reversed_cents' => 'integer',
    ];

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class);
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function financialAllocations(): HasMany
    {
        return $this->hasMany(StripeFinancialAllocation::class);
    }

    public function stripeBalanceTransactions(): HasMany
    {
        return $this->hasMany(StripeBalanceTransaction::class);
    }
}
