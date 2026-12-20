<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StripeFinancialAllocation extends Model
{
    protected $fillable = [
        'stripe_financial_record_id',
        'paiement_boutique_id',
        'gross_cents',
        'commission_cents',
        'net_cents',
        'reversal_requested_cents',
        'reversed_cents',
        'reversal_status',
        'stripe_transfer_reversal_id',
        'reversal_error',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_cents' => 'integer',
            'commission_cents' => 'integer',
            'net_cents' => 'integer',
            'reversal_requested_cents' => 'integer',
            'reversed_cents' => 'integer',
            'reversed_at' => 'datetime',
        ];
    }

    public function financialRecord(): BelongsTo
    {
        return $this->belongsTo(StripeFinancialRecord::class, 'stripe_financial_record_id');
    }

    public function paiementBoutique(): BelongsTo
    {
        return $this->belongsTo(PaiementBoutique::class);
    }
}
