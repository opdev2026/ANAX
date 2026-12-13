<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class CompanySettings extends Settings
{
    public ?string $legal_name;

    public ?string $address;

    public ?string $phone;

    public ?string $timezone;

    public ?string $ein;

    public static function group(): string
    {
        return 'company';
    }
}
