<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum BarcodeType: string implements HasLabel
{
    case Upc = 'upc';
    case Ean = 'ean';
    case CaseCode = 'case_code';
    case Internal = 'internal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Upc => 'UPC',
            self::Ean => 'EAN',
            self::CaseCode => 'Case code (ITF-14 / GTIN-14)',
            self::Internal => 'Internal',
        };
    }
}
