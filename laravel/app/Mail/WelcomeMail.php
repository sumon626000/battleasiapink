<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WelcomeMail extends Mailable
{
    public function __construct(public ?string $name = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Welcome to Battle Asia - your account is ready');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.welcome', with: [
            'subject' => 'Welcome to Battle Asia',
        ]);
    }
}
