<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactSubmission extends Model
{
    protected $fillable = [
        'name',
        'email',
        'subject',
        'message',
        'recipient_email',
        'mail_status',
        'email_sent_at',
        'mail_attempt_count',
        'mail_last_error',
    ];

    protected function casts(): array
    {
        return [
            'email_sent_at' => 'datetime',
            'mail_attempt_count' => 'integer',
        ];
    }

    public function mailEvents(): HasMany
    {
        return $this->hasMany(ContactSubmissionMailEvent::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
