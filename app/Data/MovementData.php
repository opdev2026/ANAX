<?php

namespace App\Data;

use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ReasonCode;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Everything InventoryService needs for one ledger row. A move with no source location is a receipt, one with no
 * destination an issue, and one with both is a transfer or a status change (same location, different status).
 */
final readonly class MovementData
{
    public function __construct(
        public MovementType $type,
        public Product $product,
        public Lot $lot,
        public float $qty,
        public User $user,
        public ?Location $fromLocation = null,
        public ?Location $toLocation = null,
        public ?StockStatus $fromStatus = null,
        public ?StockStatus $toStatus = null,
        public ?Pallet $fromPallet = null,
        public ?Pallet $toPallet = null,
        public ?ProductUnit $unit = null,
        public ?float $unitQty = null,
        public ?int $unitCostCents = null,
        public ?Model $source = null,
        public ?ReasonCode $reason = null,
        public ?StockMovement $reverses = null,
        public ?string $notes = null,
        public ?CarbonInterface $occurredAt = null,
        public ?string $batchUuid = null,
    ) {}
}
