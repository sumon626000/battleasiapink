<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use App\Support\M16\AccountSessions;
use App\Support\M16\AdminSecurity;
use App\Support\M16\SecurityLog;
use App\Support\M16\TwoFactor;
use Illuminate\Console\Command;

/**
 * W4 — break-glass recovery for a staff member (incl. the last super admin) who lost their authenticator AND recovery
 * codes. Needs server shell access (which is the authorisation). Disables 2FA, signs the account out everywhere
 * (sessions revoked + token version bumped), audits (actor = null, meta.via = cli + OS user) and notifies the account.
 */
class AdminTwoFactorReset extends Command
{
    protected $signature = 'ba:admin-2fa-reset {email : Staff account email} {--reason= : Why (required, saved in the audit log)} {--force : Do not ask for confirmation}';

    protected $description = 'W4: reset two-factor authentication for a staff/admin account (lost device). Audited.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 5) {
            $this->error('--reason is required (at least 5 characters), e.g. --reason="Lost phone, ticket #123"');

            return self::INVALID;
        }
        $u = User::where('email', $email)->first();
        if (! $u || ! $u->isAdminRole()) {
            $this->error("No staff/admin account with email {$email}.");

            return self::FAILURE;
        }
        if (! TwoFactor::enabled($u) && ! $u->two_factor_pending_secret) {
            $this->warn("{$email} has no two-factor authentication enabled. Nothing to reset.");

            return self::SUCCESS;
        }
        $this->line("Account: {$u->email} (role {$u->role_type}".($u->role_name ? " / {$u->role_name}" : '').')');
        if (! $this->option('force') && $this->input->isInteractive()
            && ! $this->confirm('Disable 2FA, delete recovery codes and sign this account out everywhere?', false)) {
            $this->warn('Cancelled.');

            return self::FAILURE;
        }
        $osUser = function_exists('posix_geteuid') && function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null;
        $osUser ??= (string) (getenv('USER') ?: get_current_user());

        TwoFactor::disable($u);
        $n = AccountSessions::revokeAll($u, null, 'cli: 2fa reset', null);
        AdminSecurity::rotate($u);
        SecurityLog::event((int) $u->id, 'admin_two_factor_reset_cli', 'critical', ['via' => 'cli']);
        Audit::log(null, 'admin_security.2fa_reset', 'user', (string) $u->id, ['twoFactor' => true], ['twoFactor' => false, 'sessionsRevoked' => $n],
            $reason, ['via' => 'cli', 'osUser' => $osUser, 'host' => gethostname() ?: null]);
        AdminSecurity::emit('admin.two_factor_reset', $u, ['by' => 'a server administrator (CLI)'], 'admin-2fa-reset-cli:'.$u->id.':'.now()->format('YmdHis'));

        $this->info("2FA reset for {$u->email}; {$n} session(s) revoked and all tokens invalidated. Audited.");
        if (AdminSecurity::requiredBy($u) !== null) {
            $this->line('2FA is required for this account: it will be sent to enrolment on the next sign-in.');
        }

        return self::SUCCESS;
    }
}
