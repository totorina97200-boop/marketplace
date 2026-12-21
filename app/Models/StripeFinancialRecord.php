<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StripeFinancialRecord extends Model
{
    protected $fillable = [
        'stripe_object_id',
        'stripe_event_id',
        'stripe_event_created',
        'object_type',
        'commande_id',
        'stripe_payment_intent_id',
        'stripe_charge_id',
        'amount_cents',
        'currency',
        'status',
        'manual_reconciliation_required',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'stripe_event_created' => 'integer',
            'manual_reconciliation_required' => 'boolean',
        ];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(StripeFinancialAllocation::class);
    }

    public function stockAllocations(): HasMany
    {
        return $this->hasMany(StripeRefundStockAllocation::class);
    }
}
