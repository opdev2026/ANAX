<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('approvals.default_escalation_minutes', 240);
        $this->migrator->add('approvals.approval_reminder_minutes', 60);
    }
};
