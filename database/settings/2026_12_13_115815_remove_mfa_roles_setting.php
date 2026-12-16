<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->delete('security.mfa_roles');
    }

    public function down(): void
    {
        $this->migrator->add('security.mfa_roles', ['owner', 'manager', 'accountant', 'cpa']);
    }
};
