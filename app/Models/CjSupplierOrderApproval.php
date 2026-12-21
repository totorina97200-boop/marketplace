<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CjSupplierOrderApproval extends Model
{
    public const STATUS_AWAITING_REVIEW = 'awaiting_admin_review';

    public const STATUS_APPROVED_FOR_MANUAL_ORDER = 'approved_for_manual_order';

    public const STATUS_BLOCKED = 'blocked';

    protected $fillable = [
        'ligne_commande_id',
        'commande_id',
        'produit_id',
        'boutique_id',
        'cj_product_id',
        'cj_variant_id',
        'quantity',
        'status',
        'block_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function ligneCommande(): BelongsTo
    {
        return $this->belongsTo(LigneCommande::class);
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CjSupplierOrderApprovalEvent::class, 'approval_id')
            ->latest('created_at');
    }
}
