<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('inventory.count_tolerance_percent', 2.0);
        $this->migrator->add('inventory.count_tolerance_value_cents', 5000);
        $this->migrator->add('inventory.adjustment_approval_value_cents', 100000);
    }
};
