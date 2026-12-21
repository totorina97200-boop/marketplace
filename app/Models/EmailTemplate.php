<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailTemplate extends Model
{
    public const CONTACT_SUBMISSION = 'contact_submission_received';

    public const GUEST_ORDER_CONFIRMATION = 'guest_order_confirmation';

    public const PLACEHOLDERS = [
        self::CONTACT_SUBMISSION => [
            'app_name',
            'subject',
            'sender_name',
            'sender_email',
            'message',
        ],
        self::GUEST_ORDER_CONFIRMATION => [
            'first_name',
            'order_number',
            'total',
            'currency',
            'tracking_url',
        ],
    ];

    protected $fillable = [
        'template_key',
        'label',
        'subject',
        'body',
    ];

    public function events(): HasMany
    {
        return $this->hasMany(EmailTemplateEvent::class);
    }
}
