<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerEventMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, string> $details */
    public function __construct(
        public string $heading,
        public string $customerName,
        public array $details,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->heading.' | AutoBitácora',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.customer_event',
            text: 'emails.customer_event_text',
        );
    }
}
