<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Commande extends Model
{
    use HasFactory;

    protected $fillable = [
        'numero',
        'checkout_idempotency_key',
        'user_id',
        'customer_first_name',
        'customer_last_name',
        'customer_email',
        'tracking_token',
        'tracking_token_hash',
        'confirmation_email_sent_at',
        'total',
        'statut',
        'statut_paiement',
        'commission_plateforme',
        'montant_commercants',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'payment_expires_at',
        'stock_restitue',
        'stock_restored_at',
        'stock_restored_reason',
        'livraison_confirmee',
        'livraison_confirmee_par',
        'livraison_confirmee_le',
        'livraison_confirmee_par_user_id',
        'paid_at',
        'preparation_started_at',
        'shipped_at',
        'items_subtotal',
        'delivery_fee',
        'delivery_mode',
        'delivery_destination_id',
        'delivery_rate_id',
        'delivery_quote_status',
        'delivery_estimate_min_days',
        'delivery_estimate_max_days',
        'delivery_quote_expires_at',
        'currency',
        'fx_rate_to_eur',
        'fx_rate_at',
        'fx_source',
        'delivery_provider',
        'delivery_carrier_name',
        'delivery_service_code',
        'delivery_service_name',
        'delivery_provider_quote_id',
        'delivery_provider_amount',
        'delivery_provider_currency',
        'delivery_provider_fx_rate_to_eur',
        'delivery_provider_fx_at',
        'delivery_estimate_at',
        'delivery_snapshot_destination_code',
        'delivery_snapshot_destination_name',
        'delivery_snapshot_commune',
        'delivery_snapshot_zone',
        'delivery_snapshot_item_quantity',
        'delivery_snapshot_weight_grams',
        'delivery_snapshot_base_fee_eur',
        'delivery_snapshot_fixed_surcharge_eur',
        'delivery_snapshot_weight_surcharge_eur',
        'delivery_snapshot_quantity_surcharge_eur',
        'delivery_snapshot_margin_percent',
        'delivery_snapshot_final_fee',
        'delivery_snapshot_currency',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'commission_plateforme' => 'decimal:2',
        'montant_commercants' => 'decimal:2',
        'payment_expires_at' => 'datetime',
        'tracking_token' => 'encrypted',
        'confirmation_email_sent_at' => 'datetime',
        'stock_restitue' => 'boolean',
        'stock_restored_at' => 'datetime',
        'livraison_confirmee' => 'boolean',
        'livraison_confirmee_le' => 'datetime',
        'paid_at' => 'datetime',
        'preparation_started_at' => 'datetime',
        'shipped_at' => 'datetime',
        'items_subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'delivery_estimate_min_days' => 'integer',
        'delivery_estimate_max_days' => 'integer',
        'delivery_quote_expires_at' => 'datetime',
        'fx_rate_to_eur' => 'decimal:10',
        'fx_rate_at' => 'datetime',
        'delivery_provider_amount' => 'decimal:2',
        'delivery_provider_fx_rate_to_eur' => 'decimal:10',
        'delivery_provider_fx_at' => 'datetime',
        'delivery_estimate_at' => 'datetime',
        'delivery_snapshot_item_quantity' => 'integer',
        'delivery_snapshot_weight_grams' => 'integer',
        'delivery_snapshot_base_fee_eur' => 'decimal:2',
        'delivery_snapshot_fixed_surcharge_eur' => 'decimal:2',
        'delivery_snapshot_weight_surcharge_eur' => 'decimal:2',
        'delivery_snapshot_quantity_surcharge_eur' => 'decimal:2',
        'delivery_snapshot_margin_percent' => 'decimal:2',
        'delivery_snapshot_final_fee' => 'decimal:2',
    ];

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function livraisonConfirmeePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'livraison_confirmee_par_user_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneCommande::class);
    }

    public function cjSupplierOrderApprovals(): HasMany
    {
        return $this->hasMany(CjSupplierOrderApproval::class);
    }

    public function adresseLivraison(): HasOne
    {
        return $this->hasOne(AdresseLivraison::class);
    }

    public function paiementsBoutiques(): HasMany
    {
        return $this->hasMany(PaiementBoutique::class);
    }

    public function stripeFinancialRecords(): HasMany
    {
        return $this->hasMany(StripeFinancialRecord::class);
    }

    public function stripeBalanceTransactions(): HasMany
    {
        return $this->hasMany(StripeBalanceTransaction::class);
    }

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CommandeDocument::class);
    }

    public function deliveryDestination(): BelongsTo
    {
        return $this->belongsTo(DeliveryDestination::class, 'delivery_destination_id');
    }

    public function deliveryRate(): BelongsTo
    {
        return $this->belongsTo(DeliveryRate::class, 'delivery_rate_id');
    }

    public function deliveryPackages(): HasMany
    {
        return $this->hasMany(DeliveryPackage::class, 'commande_id');
    }

    public function deliveryEvents(): HasMany
    {
        return $this->hasMany(DeliveryEvent::class, 'commande_id')->orderBy('occurred_at');
    }
}
