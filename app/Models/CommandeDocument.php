<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommandeDocument extends Model
{
    protected $fillable = [
        'commande_id',
        'package_id',
        'facture_id',
        'boutique_id',
        'uploaded_by',
        'document_type',
        'source',
        'provider',
        'storage_path',
        'original_file_name',
        'mime_type',
        'document_date',
    ];

    protected function casts(): array
    {
        return ['document_date' => 'date'];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(DeliveryPackage::class, 'package_id');
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
