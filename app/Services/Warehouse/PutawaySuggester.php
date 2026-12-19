<?php

namespace App\Services\Warehouse;

use App\Enums\LocationType;
use App\Enums\PutawayTaskStatus;
use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\PutawayTask;
use App\Models\StockBalance;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Collection;

/**
 * Proposes and checks storage bins for put-away.
 *
 * Order of preference: the product's default location, then its fixed pick bin, then the nearest free bin (same zone
 * first, then by pick sequence). A bin is full when its occupied loads plus the put-away tasks already sent to it
 * reach capacity_pallets. Each balance row with stock counts as one load. capacity_cuft and max_weight_lb are not
 * enforced yet (they need product volume and weight per base unit).
 */
class PutawaySuggester
{
    /**
     * @return list<LocationType>
     */
    public static function storageTypes(): array
    {
        return [LocationType::Storage, LocationType::PickFace, LocationType::Bulk];
    }

    /**
     * The bin to suggest for this product, or null when no bin in the warehouse has room.
     */
    public function suggest(Product $product, Warehouse $warehouse, float $qtyBase): ?Location
    {
        $default = $product->default_location_id !== null
            ? Location::query()->find($product->default_location_id)
            : null;

        if ($default !== null && $this->binProblem($default, $product, $qtyBase) === null) {
            return $default;
        }

        $fixed = Location::query()
            ->where('warehouse_id', $warehouse->getKey())
            ->where('fixed_product_id', $product->getKey())
            ->orderBy('id')
            ->get()
            ->first(fn (Location $bin): bool => $this->binProblem($bin, $product, $qtyBase) === null);

        if ($fixed !== null) {
            return $fixed;
        }

        $candidates = $this->candidatesInWarehouse($warehouse, $default?->zone_id);
        $loads = $this->occupiedLoads($candidates->pluck('id')->all());

        return $candidates->first(fn (Location $bin): bool => $this->hasRoom($bin, $loads[$bin->getKey()] ?? 0));
    }

    /**
     * Why this bin cannot take the stock, or null when it can.
     */
    public function binProblem(Location $bin, Product $product, float $qtyBase, ?int $ignoreTaskId = null): ?string
    {
        if (! $bin->is_active) {
            return 'the location is inactive';
        }

        if (! in_array($bin->type, self::storageTypes(), true)) {
            return 'it is a '.strtolower($bin->type?->getLabel() ?? 'non-storage').' location, and put-away goes to a storage bin';
        }

        if ($bin->is_system) {
            return 'it is a system location';
        }

        if ($bin->is_frozen || ($bin->zone_id !== null && Location::query()->whereKey($bin->getKey())->whereHas('zone', fn ($zone) => $zone->where('is_frozen', true))->exists())) {
            return 'it is frozen for counting';
        }

        if ($bin->allowed_status !== StockStatus::Available) {
            return 'it does not accept available stock';
        }

        $loads = $this->occupiedLoads([$bin->getKey()], $ignoreTaskId)[$bin->getKey()] ?? 0;

        return $this->hasRoom($bin, $loads) ? null : 'it is full';
    }

    /**
     * @param  list<int>  $locationIds
     * @return array<int, int> Occupied loads per location: balance rows with stock plus open put-away tasks sent there.
     */
    public function occupiedLoads(array $locationIds, ?int $ignoreTaskId = null): array
    {
        if ($locationIds === []) {
            return [];
        }

        $stocked = StockBalance::query()
            ->whereIn('location_id', $locationIds)
            ->where('qty_on_hand', '>', 0)
            ->selectRaw('location_id, COUNT(*) as loads')
            ->groupBy('location_id')
            ->pluck('loads', 'location_id')
            ->map(fn ($loads): int => (int) $loads)
            ->all();

        $incoming = PutawayTask::query()
            ->whereIn('suggested_location_id', $locationIds)
            ->whereIn('status', [PutawayTaskStatus::Pending->value, PutawayTaskStatus::InProgress->value])
            ->when($ignoreTaskId !== null, fn ($query) => $query->whereKeyNot($ignoreTaskId))
            ->selectRaw('suggested_location_id, COUNT(*) as loads')
            ->groupBy('suggested_location_id')
            ->pluck('loads', 'suggested_location_id')
            ->map(fn ($loads): int => (int) $loads)
            ->all();

        $totals = [];

        foreach ($locationIds as $locationId) {
            $totals[$locationId] = ($stocked[$locationId] ?? 0) + ($incoming[$locationId] ?? 0);
        }

        return $totals;
    }

    /**
     * Storage bins of the warehouse that are open for put-away, nearest first: the zone of the default location
     * before the others, then pick sequence.
     *
     * @return Collection<int, Location>
     */
    private function candidatesInWarehouse(Warehouse $warehouse, ?int $preferredZoneId): Collection
    {
        return Location::query()
            ->where('warehouse_id', $warehouse->getKey())
            ->whereIn('type', array_map(fn (LocationType $type): string => $type->value, self::storageTypes()))
            ->where('is_active', true)
            ->where('is_frozen', false)
            ->where('is_system', false)
            ->where('allowed_status', StockStatus::Available->value)
            ->whereDoesntHave('zone', fn ($zone) => $zone->where('is_frozen', true))
            ->when($preferredZoneId !== null, fn ($query) => $query->orderByRaw('CASE WHEN zone_id = ? THEN 0 ELSE 1 END', [$preferredZoneId]))
            ->orderBy('pick_sequence')
            ->orderBy('id')
            ->limit(500)
            ->get();
    }

    private function hasRoom(Location $bin, int $occupiedLoads): bool
    {
        return $bin->capacity_pallets === null || $occupiedLoads < $bin->capacity_pallets;
    }
}
