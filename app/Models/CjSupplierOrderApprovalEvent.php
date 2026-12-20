<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CjSupplierOrderApprovalEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'approval_id',
        'action',
        'evidence',
        'actor_id',
        'actor_label',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(CjSupplierOrderApproval::class, 'approval_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
