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
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Confirmation du transfert de propriété - '.$this->companyName,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.company-ownership-transfer',
        );
    }
}
