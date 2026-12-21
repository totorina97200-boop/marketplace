<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StripeRefundStockAllocation extends Model
{
    protected $fillable = [
        'stripe_financial_record_id',
        'ligne_commande_id',
        'quantity',
        'gross_cents',
        'actor_id',
        'evidence',
        'stock_restored_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'gross_cents' => 'integer',
            'stock_restored_at' => 'datetime',
        ];
    }

    public function financialRecord(): BelongsTo
    {
        return $this->belongsTo(StripeFinancialRecord::class, 'stripe_financial_record_id');
    }

    public function ligneCommande(): BelongsTo
    {
        return $this->belongsTo(LigneCommande::class, 'ligne_commande_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
