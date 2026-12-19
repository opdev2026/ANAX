<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('receiving.over_receipt_tolerance_percent', 0.0);
        $this->migrator->add('receiving.default_min_shelf_life_days', null);
    }
};
