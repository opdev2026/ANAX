<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum KitBuildType: string implements HasLabel
{
    case Build = 'build';
    case Break = 'break';

    public function getLabel(): string
    {
        return match ($this) {
            self::Build => 'Build',
            self::Break => 'Break',
        };
    }
}
