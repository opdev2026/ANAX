<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('inventory.short_dated_days_default', 90);
        $this->migrator->add('inventory.closeout_days_default', 30);
        $this->migrator->add('inventory.expiry_alert_days', [90, 60, 30]);
        $this->migrator->add('inventory.slow_moving_days', 60);
        $this->migrator->add('inventory.closeout_review_weekday', 'monday');
    }
};
