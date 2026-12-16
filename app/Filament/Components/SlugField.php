<?php

namespace App\Filament\Components;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;

/**
 * Slug from a name, filled in the browser. The slug follows the name only while it is still the generated value
 * (tracked in the hidden slug_auto field), so a hand-typed slug is never overwritten. Auto-fill is for create forms.
 */
class SlugField
{
    public const string AUTO_FIELD = 'slug_auto';

    public static function slug(string $name = 'slug'): TextInput
    {
        return TextInput::make($name)
            ->required()
            ->maxLength(255)
            ->unique(ignoreRecord: true);
    }

    public static function companion(): Hidden
    {
        return Hidden::make(self::AUTO_FIELD)->dehydrated(false);
    }

    /**
     * Attaches the browser-side slug generation to the name field.
     */
    public static function autoFillFrom(TextInput $source, bool $enabled = true): TextInput
    {
        if (! $enabled) {
            return $source;
        }

        return $source->afterStateUpdatedJs(<<<'JS'
            const slug = ($state ?? '').toString()
                .normalize('NFKD').replace(/[̀-ͯ]/g, '')
                .toLowerCase().trim()
                .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

            if (! $get('slug') || $get('slug') === $get('slug_auto')) {
                $set('slug', slug);
                $set('slug_auto', slug);
            }
            JS);
    }
}
