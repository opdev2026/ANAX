<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ProductStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Active = 'active';
    case Inactive = 'inactive';
    case Discontinued = 'discontinued';

    /**
     * Discontinued is terminal; every other status can be (re)activated or moved to Discontinued.
     */
    public function canBeActivated(): bool
    {
        return $this !== self::Discontinued;
    }

    public function canBeDiscontinued(): bool
    {
        return $this !== self::Discontinued;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Discontinued => 'Discontinued',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Active => 'success',
            self::Inactive => 'warning',
            self::Discontinued => 'danger',
        };
    }
}
