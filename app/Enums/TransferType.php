<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TransferType: string implements HasLabel
{
    case BinToBin = 'bin_to_bin';
    case WarehouseToWarehouse = 'warehouse_to_warehouse';

    public function getLabel(): string
    {
        return match ($this) {
            self::BinToBin => 'Bin to bin',
            self::WarehouseToWarehouse => 'Warehouse to warehouse',
        };
    }
}
