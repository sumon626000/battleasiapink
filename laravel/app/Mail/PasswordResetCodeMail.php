<?php

namespace App\Mail;

use App\Support\VerificationService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetCodeMail extends Mailable
{
    public function __construct(
        public string $code,
        public ?string $name = null,
        public int $ttl = VerificationService::TTL_MINUTES,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your Battle Asia password reset code: {$this->code}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password-reset-code', with: [
            'subject' => "Your Battle Asia password reset code: {$this->code}",
        ]);
    }
}
