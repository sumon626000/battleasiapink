<?php

namespace App\Mail\Transport;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through PHP's native mail() function.
 *
 * Hostinger shared hosting disables proc_open(), so Laravel's default `sendmail`
 * transport cannot run, and there is no authenticated SMTP mailbox available via
 * collaborator access. PHP mail() hands the message to the server's local MTA
 * (Exim) directly, which relays mail for the hosted domain without proc_open or
 * SMTP credentials. Registered as the `phpmail` mailer in AppServiceProvider.
 */
class PhpMailTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $to = implode(', ', array_map(
            static fn (Address $a) => $a->toString(),
            $email->getTo()
        ));

        $subject = $email->getSubject() ?? '';

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        $body = is_string($html) && $html !== '' ? $html : (string) $text;

        $headers = [];
        $from = $email->getFrom();
        if (! empty($from)) {
            $headers[] = 'From: '.$from[0]->toString();
        }
        $reply = $email->getReplyTo();
        if (! empty($reply)) {
            $headers[] = 'Reply-To: '.$reply[0]->toString();
        }
        $cc = $email->getCc();
        if (! empty($cc)) {
            $headers[] = 'Cc: '.implode(', ', array_map(static fn (Address $a) => $a->toString(), $cc));
        }
        $headers[] = 'MIME-Version: 1.0';
        if (is_string($html) && $html !== '') {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        }

        $ok = @mail($to, $subject, $body, implode("\r\n", $headers));

        if (! $ok) {
            throw new \RuntimeException('PHP mail() failed to queue the message for '.$to);
        }
    }

    public function __toString(): string
    {
        return 'phpmail://';
    }
}
