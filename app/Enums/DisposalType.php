<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What the stock leaves the building for. Each type issues stock with its own movement type.
 */
enum DisposalType: string implements HasLabel
{
    case Disposal = 'disposal';
    case Sample = 'sample';
    case Donation = 'donation';
    case InternalUse = 'internal_use';

    public function movementType(): MovementType
    {
        return match ($this) {
            self::Disposal => MovementType::Disposal,
            self::Sample => MovementType::Sample,
            self::Donation => MovementType::Donation,
            self::InternalUse => MovementType::InternalUse,
        };
    }

    /** Samples and donations go to someone, so they need a recipient. */
    public function requiresRecipient(): bool
    {
        return in_array($this, [self::Sample, self::Donation], true);
    }

    /** Disposal of stock always needs a photo, whatever the reason code says. */
    public function requiresPhoto(): bool
    {
        return $this === self::Disposal;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Disposal => 'Disposal',
            self::Sample => 'Sample',
            self::Donation => 'Donation',
            self::InternalUse => 'Internal use',
        };
    }
}
