<?php

namespace App\Mail;

use App\Models\ContactSubmission;
use App\Models\EmailTemplate;
use App\Services\EmailTemplateService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactSubmissionReceived extends Mailable
{
    use Queueable, SerializesModels;

    public string $emailSubject;

    public string $emailBody;

    public function __construct(public ContactSubmission $submission)
    {
        $content = app(EmailTemplateService::class)->render(
            EmailTemplate::CONTACT_SUBMISSION,
            [
                'app_name' => (string) config('app.name'),
                'subject' => $submission->subject,
                'sender_name' => $submission->name,
                'sender_email' => $submission->email,
                'message' => $submission->message,
            ],
            'Contact '.config('app.name').' : '.$submission->subject,
            "Nouveau message de contact\n\nDe : {$submission->name} ({$submission->email})\n\nSujet : {$submission->subject}\n\n{$submission->message}\n\nRépondez directement à ce courriel pour contacter le visiteur.\n\n— ".config('app.name')
        );
        $this->emailSubject = $content['subject'];
        $this->emailBody = $content['body'];
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [
                new Address($this->submission->email, $this->submission->name),
            ],
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.configurable-notification',
            with: [
                'emailBody' => $this->emailBody,
            ],
        );
    }
}
