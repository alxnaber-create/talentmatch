<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CompanyOwnershipTransferRequested extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $companyName,
        public readonly string $requesterName,
        public readonly string $confirmationUrl,
        public readonly string $recipientLocale = 'fr',
    ) {
    }

    public function envelope(): Envelope
    {
        $recipientLocale = in_array($this->recipientLocale, ['fr', 'en', 'de', 'es'], true) ? $this->recipientLocale : 'fr';

        return new Envelope(
            subject: __('notifications.transfer_subject', ['company' => $this->companyName], $recipientLocale),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.company-ownership-transfer',
            with: ['locale' => in_array($this->recipientLocale, ['fr', 'en', 'de', 'es'], true) ? $this->recipientLocale : 'fr'],
        );
    }
}
