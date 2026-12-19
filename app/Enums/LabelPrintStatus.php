<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LabelPrintStatus: string implements HasColor, HasLabel
{
    case Queued = 'queued';
    case Printed = 'printed';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Printed => 'Printed',
            self::Failed => 'Failed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Queued => 'warning',
            self::Printed => 'success',
            self::Failed => 'danger',
        };
    }
}
