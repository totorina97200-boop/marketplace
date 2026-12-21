<?php

namespace App\Mail;

use App\Models\Commande;
use App\Models\EmailTemplate;
use App\Services\EmailTemplateService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GuestOrderConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public string $emailSubject;

    public string $emailBody;

    public function __construct(
        public Commande $commande,
        public string $trackingUrl
    ) {
        $formattedTotal = number_format((float) $commande->total, 2, ',', ' ');
        $currency = strtoupper($commande->currency ?: 'eur');
        $content = app(EmailTemplateService::class)->render(
            EmailTemplate::GUEST_ORDER_CONFIRMATION,
            [
                'first_name' => (string) $commande->customer_first_name,
                'order_number' => (string) $commande->numero,
                'total' => $formattedTotal,
                'currency' => $currency,
                'tracking_url' => $trackingUrl,
            ],
            'Confirmation de votre commande '.$commande->numero,
            "Bonjour {$commande->customer_first_name},\n\nVotre paiement de la commande {$commande->numero} a été confirmé.\n\nMontant : {$formattedTotal} {$currency}\n\nSuivre la commande : {$trackingUrl}\n\nConservez ce lien personnel pour retrouver les informations de livraison."
        );
        $this->emailSubject = $content['subject'];
        $this->emailBody = $content['body'];
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.configurable-notification',
            with: [
                'emailBody' => $this->emailBody,
                'trackingUrl' => $this->trackingUrl,
            ],
        );
    }
}
