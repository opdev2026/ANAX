<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CertificateType: string implements HasLabel
{
    case ResalePermit = 'resale_permit';
    case GovernmentId = 'government_id';
    case TaxExemption = 'tax_exemption';

    public function getLabel(): string
    {
        return match ($this) {
            self::ResalePermit => 'Resale permit',
            self::GovernmentId => 'Government ID',
            self::TaxExemption => 'Tax exemption',
        };
    }
}
