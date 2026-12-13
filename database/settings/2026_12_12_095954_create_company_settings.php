<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('company.legal_name', null);
        $this->migrator->add('company.address', null);
        $this->migrator->add('company.phone', null);
        $this->migrator->add('company.timezone', 'America/Los_Angeles');
        $this->migrator->add('company.ein', null);
    }
};
