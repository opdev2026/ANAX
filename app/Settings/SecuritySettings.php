<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class SecuritySettings extends Settings
{
    public int $max_failed_logins;

    public int $lockout_minutes;

    public int $session_timeout_minutes;

    public int $password_min_length;

    public bool $password_requires_symbols;

    /**
     * @var list<string>
     */
    public array $mfa_roles;

    public static function group(): string
    {
        return 'security';
    }
}
