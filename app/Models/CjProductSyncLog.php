<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CjProductSyncLog extends Model
{
    protected $fillable = [
        'produit_id',
        'operation',
        'status',
        'reason',
        'http_status',
        'api_code',
        'supplier_price_usd',
        'previous_supplier_price_usd',
        'stock_before',
        'stock_after',
    ];

    protected $casts = [
        'supplier_price_usd' => 'decimal:2',
        'previous_supplier_price_usd' => 'decimal:2',
        'stock_before' => 'integer',
        'stock_after' => 'integer',
    ];

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }
}
