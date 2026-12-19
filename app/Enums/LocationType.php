<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LocationType: string implements HasLabel
{
    case Receiving = 'receiving';
    case Storage = 'storage';
    case PickFace = 'pick_face';
    case Bulk = 'bulk';
    case Quarantine = 'quarantine';
    case Damaged = 'damaged';
    case Returns = 'returns';
    case Expired = 'expired';
    case Staging = 'staging';
    case Counter = 'counter';
    case InTransit = 'in_transit';

    /**
     * Locations holding stock that can be promised to a customer (storage, pick, bulk and counter).
     *
     * @return list<self>
     */
    public static function sellable(): array
    {
        return [self::Storage, self::PickFace, self::Bulk, self::Counter];
    }

    /**
     * The stock status a location of this type accepts by default.
     */
    public function defaultStatus(): StockStatus
    {
        return match ($this) {
            self::Quarantine => StockStatus::Quarantine,
            self::Damaged => StockStatus::Damaged,
            self::Returns => StockStatus::Returned,
            self::Expired => StockStatus::Expired,
            default => StockStatus::Available,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Receiving => 'Receiving',
            self::Storage => 'Storage',
            self::PickFace => 'Pick face',
            self::Bulk => 'Bulk',
            self::Quarantine => 'Quarantine',
            self::Damaged => 'Damaged',
            self::Returns => 'Returns',
            self::Expired => 'Expired',
            self::Staging => 'Staging',
            self::Counter => 'Counter',
            self::InTransit => 'In transit',
        };
    }
}
