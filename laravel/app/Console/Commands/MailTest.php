<?php

namespace App\Console\Commands;

use App\Mail\NoticeMail;
use App\Mail\PasswordChangedMail;
use App\Mail\PasswordResetCodeMail;
use App\Mail\VerificationCodeMail;
use App\Mail\WelcomeMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailTest extends Command
{
    protected $signature = 'mail:test {to : Recipient email address} {--type=verify : verify|reset|changed|welcome|notice|all}';

    protected $description = 'Send the branded transactional email templates to an address to verify SMTP + rendering';

    public const TYPES = ['verify', 'reset', 'changed', 'welcome', 'notice'];

    public function handle(): int
    {
        $to = (string) $this->argument('to');
        $type = strtolower((string) $this->option('type'));

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error("Invalid email address: {$to}");

            return self::INVALID;
        }

        $types = $type === 'all' ? self::TYPES : [$type];
        foreach ($types as $t) {
            if (! in_array($t, self::TYPES, true)) {
                $this->error("Unknown type '{$t}'. Use: ".implode('|', self::TYPES).'|all');

                return self::INVALID;
            }
        }

        $this->line(sprintf('Mailer: <info>%s</info>  host=%s port=%s scheme=%s from=%s',
            config('mail.default'),
            config('mail.mailers.smtp.host'),
            config('mail.mailers.smtp.port'),
            config('mail.mailers.smtp.scheme') ?? 'auto',
            config('mail.from.address'),
        ));

        $failed = 0;
        foreach ($types as $t) {
            try {
                Mail::to($to)->send($this->build($t));
                $this->info("  [ok]   {$t} -> {$to}");
            } catch (Throwable $e) {
                $failed++;
                $this->error("  [fail] {$t}: ".$e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function build(string $type): \Illuminate\Mail\Mailable
    {
        $name = 'Test Player';

        return match ($type) {
            'verify' => new VerificationCodeMail('123456', $name),
            'reset' => new PasswordResetCodeMail('654321', $name),
            'changed' => new PasswordChangedMail('test@example.com', $name, '203.0.113.42'),
            'welcome' => new WelcomeMail($name),
            'notice' => new NoticeMail(
                'Weekend Tournament: Double BAC Rewards',
                "This weekend every ranked match pays <strong>2x BAC</strong>.\n\nJoin from the Play tab between Friday 18:00 and Sunday 23:59 (BST). Good luck, see you in the arena!",
                $name,
                'Event',
                'https://battleasia.gg/user/play',
                'Join the event',
            ),
        };
    }
}
