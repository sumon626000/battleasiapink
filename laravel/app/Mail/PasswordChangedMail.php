<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordChangedMail extends Mailable
{
    public string $changedAt;

    public function __construct(
        public string $email,
        public ?string $name = null,
        public ?string $ip = null,
        ?\DateTimeInterface $at = null,
    ) {
        $this->changedAt = ($at ? \Carbon\Carbon::instance($at) : now())->format('d M Y, H:i').' UTC';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Battle Asia password was changed');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password-changed', with: [
            'subject' => 'Your Battle Asia password was changed',
        ]);
    }
}
