<?php

namespace App\Filament\Components;

use Filament\Forms\Components\TextInput;

/**
 * Money field: entered and shown in dollars, stored in integer cents.
 */
class MoneyInput
{
    public static function make(string $name, bool $allowNegative = false): TextInput
    {
        return TextInput::make($name)
            ->prefix('$')
            ->numeric()
            ->minValue($allowNegative ? null : 0)
            ->step(0.01)
            ->formatStateUsing(fn (mixed $state): ?string => self::centsToDollars($state))
            ->dehydrateStateUsing(fn (mixed $state): ?int => self::dollarsToCents($state));
    }

    /**
     * Display text for a cents value, e.g. 1250 => "12.50". Null stays null.
     */
    public static function centsToDollars(mixed $cents): ?string
    {
        if ($cents === null || $cents === '') {
            return null;
        }

        return number_format(((int) $cents) / 100, 2, '.', '');
    }

    /**
     * Stored value for a dollar entry, e.g. "12.505" => 1251 (rounded to the cent). Empty stays null.
     */
    public static function dollarsToCents(mixed $dollars): ?int
    {
        if ($dollars === null || $dollars === '') {
            return null;
        }

        return (int) round(((float) $dollars) * 100);
    }

    /**
     * Table and infolist text for a cents value: "$12.50", or a dash when there is no value.
     */
    public static function format(?int $cents): string
    {
        return $cents === null ? '—' : '$'.number_format($cents / 100, 2);
    }
}
