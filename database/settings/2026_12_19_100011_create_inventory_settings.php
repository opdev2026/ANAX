<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('inventory.costing_method', 'weighted_average');
        $this->migrator->add('inventory.costing_locked', false);
    }
};
