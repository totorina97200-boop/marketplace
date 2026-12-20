<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StripeBalanceTransaction extends Model
{
    protected $fillable = [
        'source_reference',
        'stripe_source_type',
        'stripe_source_id',
        'source_sequence',
        'commande_id',
        'paiement_boutique_id',
        'stripe_financial_record_id',
        'stripe_balance_transaction_id',
        'stripe_event_id',
        'stripe_event_created',
        'amount_cents',
        'fee_cents',
        'net_cents',
        'currency',
        'balance_status',
        'balance_type',
        'reporting_category',
        'fee_details',
        'sync_status',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'source_sequence' => 'integer',
            'stripe_event_created' => 'integer',
            'amount_cents' => 'integer',
            'fee_cents' => 'integer',
            'net_cents' => 'integer',
            'fee_details' => 'array',
        ];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class);
    }

    public function paiementBoutique(): BelongsTo
    {
        return $this->belongsTo(PaiementBoutique::class);
    }

    public function financialRecord(): BelongsTo
    {
        return $this->belongsTo(
            StripeFinancialRecord::class,
            'stripe_financial_record_id'
        );
    }
}
