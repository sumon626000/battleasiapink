<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Generic admin announcement. $body is trusted admin HTML (plain text is auto-wrapped in <p>).
 */
class NoticeMail extends Mailable
{
    public string $body;

    public function __construct(
        public string $title,
        string $body,
        public ?string $name = null,
        public ?string $label = null,
        public ?string $ctaUrl = null,
        public ?string $ctaLabel = null,
    ) {
        $this->body = self::normalizeBody($body);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notice', with: [
            'subject' => $this->title,
        ]);
    }

    /**
     * - Body with block-level HTML (<p>, <div>, <ul>, <table>...): passed through as-is.
     * - Body with only inline tags (<strong>, <a>...): newlines become paragraphs / <br>.
     * - Plain text: escaped, then newlines become paragraphs / <br>.
     */
    private static function normalizeBody(string $body): string
    {
        $body = trim($body);
        if ($body === '') {
            return $body;
        }
        if (preg_match('/<(p|div|br|ul|ol|li|table|h[1-6]|blockquote)\b/i', $body)) {
            return $body;
        }
        $isPlain = $body === strip_tags($body);
        $paras = preg_split('/\R{2,}/', $body) ?: [$body];

        return implode('', array_map(
            fn (string $p) => '<p style="margin:0 0 14px 0;">'.nl2br($isPlain ? e(trim($p)) : trim($p)).'</p>',
            $paras
        ));
    }
}
