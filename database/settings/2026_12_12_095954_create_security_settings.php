<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('security.max_failed_logins', 5);
        $this->migrator->add('security.lockout_minutes', 15);
        $this->migrator->add('security.session_timeout_minutes', 120);
        $this->migrator->add('security.password_min_length', 12);
        $this->migrator->add('security.password_requires_symbols', true);
        $this->migrator->add('security.mfa_roles', ['owner', 'manager', 'accountant', 'cpa']);
    }
};
