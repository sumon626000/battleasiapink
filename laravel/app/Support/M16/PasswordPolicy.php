<?php

namespace App\Support\M16;

use App\Support\Settings;

/** Module 16B — password policy from Settings Hub + offline common/breached password screening. */
class PasswordPolicy
{
    private const COMMON = [
        '123456', '123456789', '12345678', 'password', 'qwerty123', 'qwerty', '1q2w3e4r', '111111', '123123', 'abc123',
        'password1', 'iloveyou', '000000', 'admin123', 'welcome', 'welcome1', 'monkey', 'dragon', 'letmein', 'football',
        'baseball', 'sunshine', 'princess', 'qwertyuiop', 'passw0rd', 'password123', 'p@ssw0rd', 'p@ssword', 'zaq12wsx',
        '1qaz2wsx', 'asdfghjkl', 'trustno1', 'superman', 'batman', 'master', 'shadow', 'michael', 'charlie', 'killer',
        'pubgmobile', 'freefire', 'battleasia', 'bangladesh', 'pakistan', 'india123', 'gaming123', 'gamer123',
        'changeme', 'changeme123', 'newpassword', 'secret123', 'admin@123', 'Aa123456', 'aa123456', 'q1w2e3r4',
        'qwe123', 'qwer1234', 'abcd1234', '12341234', '87654321', '987654321', '1234567890', 'iloveyou1', 'love123',
    ];

    /** @return array{ok:bool,errors:array<int,string>,rules:array<string,mixed>} */
    public static function check(string $password, ?string $username = null, ?string $email = null): array
    {
        $rules = self::rules();
        $errors = [];
        if (mb_strlen($password) < $rules['minLength']) {
            $errors[] = "Use at least {$rules['minLength']} characters.";
        }
        if ($rules['mixedCase'] && (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password))) {
            $errors[] = 'Use both upper- and lower-case letters.';
        }
        if ($rules['number'] && ! preg_match('/\d/', $password)) {
            $errors[] = 'Add at least one number.';
        }
        if ($rules['symbol'] && ! preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = 'Add at least one symbol.';
        }
        if ($rules['blockCommon']) {
            $lower = strtolower($password);
            $common = array_map('strtolower', self::COMMON);
            $stripped = preg_replace('/[\d!@#$%^&*._-]+$/', '', $lower);
            if (in_array($lower, $common, true) || ($stripped !== '' && in_array($stripped, $common, true) && strlen($stripped) >= 6)) {
                $errors[] = 'This password is too common or has appeared in data breaches.';
            }
            foreach (array_filter([strtolower((string) $username), strtolower(strtok((string) $email, '@') ?: '')]) as $ident) {
                if (strlen($ident) >= 4 && str_contains($lower, $ident)) {
                    $errors[] = 'Do not include your username or email in the password.';
                    break;
                }
            }
        }

        return ['ok' => $errors === [], 'errors' => $errors, 'rules' => $rules];
    }

    /** @return array{minLength:int,mixedCase:bool,number:bool,symbol:bool,blockCommon:bool} */
    public static function rules(): array
    {
        return [
            'minLength' => max(8, (int) Settings::get('account_security.password_min_length', 10)),
            'mixedCase' => (bool) Settings::get('account_security.password_require_mixed_case', true),
            'number' => (bool) Settings::get('account_security.password_require_number', true),
            'symbol' => (bool) Settings::get('account_security.password_require_symbol', false),
            'blockCommon' => (bool) Settings::get('account_security.password_block_common', true),
        ];
    }
}
