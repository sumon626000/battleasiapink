<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Foundation (M00): email rendered from a notification template by App\Support\Events.
 * $body is already-rendered HTML (template variables HTML-escaped); $text is the plain-text fallback.
 * Reuses the branded `emails.notice` layout. Not ShouldQueue: the notification outbox is the queue.
 */
class EventMail extends Mailable
{
    public function __construct(
        public string $title,
        public string $body,
        public string $text,
        public ?string $name = null,
        public ?string $label = null,
        public ?string $ctaUrl = null,
        public ?string $ctaLabel = null,
        public ?string $replyToAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->title,
            replyTo: $this->replyToAddress ? [new Address($this->replyToAddress)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.notice',
            text: 'emails.event-text',
            with: [
                'subject' => $this->title,
                'preheader' => Str::limit(trim((string) preg_replace('/\s+/', ' ', $this->text)), 120),
            ],
        );
    }
}
