<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('purchasing.cost_increase_alert_percent', 10.0);
        $this->migrator->add('purchasing.review_days', 7);
        $this->migrator->add('purchasing.sales_velocity_days', 30);
    }
};
