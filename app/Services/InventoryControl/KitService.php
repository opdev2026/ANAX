<?php

namespace App\Services\InventoryControl;

use App\Enums\KitBuildState;
use App\Enums\KitBuildType;
use App\Enums\LocationType;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Models\KitBuild;
use App\Models\KitBuildLine;
use App\Models\KitComponent;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Kits and assortments: a bill of components (assembly only), builds that take components FEFO and receive a kit lot whose
 * cost is the sum of its components and whose expiry is the earliest component expiry, and breaks that return the
 * components to the lots they came from.
 */
class KitService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * Replaces the bill of components of a kit. Components are soft-deleted when removed and restored when re-added.
     *
     * @param  list<array{component_product_id: int, component_unit_id: int, qty: float|string}>  $components
     *
     * @throws InventoryControlException
     */
    public function setComponents(User $user, Product $kit, array $components): void
    {
        Gate::forUser($user)->authorize('manage_kits');

        if (! $kit->is_kit) {
            throw InventoryControlException::notAKit($kit->sku);
        }

        DB::transaction(function () use ($kit, $components): void {
            $keep = [];

            foreach ($components as $component) {
                $componentId = (int) $component['component_product_id'];
                $qty = round((float) $component['qty'], 4);

                if ($componentId === $kit->getKey()) {
                    throw InventoryControlException::kitComponentInvalid('A kit cannot be its own component.');
                }

                if ($qty <= 0) {
                    throw InventoryControlException::quantityNotPositive();
                }

                $componentProduct = Product::query()->findOrFail($componentId);

                if ($componentProduct->is_kit) {
                    throw InventoryControlException::kitComponentInvalid("{$componentProduct->sku} is a kit; kits cannot contain kits.");
                }

                $existing = KitComponent::withTrashed()
                    ->where('kit_product_id', $kit->getKey())
                    ->where('component_product_id', $componentId)
                    ->first();

                if ($existing === null) {
                    KitComponent::query()->create([
                        'kit_product_id' => $kit->getKey(),
                        'component_product_id' => $componentId,
                        'component_unit_id' => (int) $component['component_unit_id'],
                        'qty' => $qty,
                    ]);
                } else {
                    $existing->restore();
                    $existing->forceFill(['component_unit_id' => (int) $component['component_unit_id'], 'qty' => $qty])->save();
                }

                $keep[] = $componentId;
            }

            KitComponent::query()
                ->where('kit_product_id', $kit->getKey())
                ->whereNotIn('component_product_id', $keep)
                ->get()
                ->each->delete();
        });
    }

    /**
     * What a build of $kitQty kits would take, lot by lot, FEFO from sellable bins in the warehouse. Nothing moves.
     *
     * @return list<array{component: Product, qty_base: float, short_base: float, picks: list<array{lot_id: int, lot_number: string, expires_on: string|null, location_id: int, pallet_id: int|null, qty_base: float}>}>
     *
     * @throws InventoryControlException
     */
    public function preview(Product $kit, Warehouse $warehouse, float $kitQty): array
    {
        $components = $this->componentsOf($kit);

        if ($components->isEmpty()) {
            throw InventoryControlException::noKitComponents($kit->sku);
        }

        $preview = [];

        foreach ($components as $component) {
            $needed = $this->baseQtyNeeded($component, $kitQty);
            $picks = [];
            $remaining = $needed;

            foreach ($this->fefoBalances($component->component_product_id, $warehouse) as $balance) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, $this->available($balance));

                if ($take <= 0) {
                    continue;
                }

                $picks[] = [
                    'lot_id' => (int) $balance->lot_id,
                    'lot_number' => (string) $balance->lot_number,
                    'expires_on' => $balance->expires_on,
                    'location_id' => (int) $balance->location_id,
                    'pallet_id' => $balance->pallet_id === null ? null : (int) $balance->pallet_id,
                    'qty_base' => round($take, 4),
                ];
                $remaining = round($remaining - $take, 4);
            }

            $preview[] = [
                'component' => $component->component,
                'qty_base' => $needed,
                'short_base' => max(0.0, $remaining),
                'picks' => $picks,
            ];
        }

        return $preview;
    }

    /**
     * Builds $kitQty kits in one bin: issues the components (FEFO), receives the kit lot, links it back to the components.
     *
     * @throws InventoryControlException
     */
    /**
     * Opens a draft kit build without moving stock: the planned assembly that build() posts later. A closeout review uses
     * it to bundle stock into a kit for a manager to finish.
     *
     * @throws InventoryControlException
     */
    public function draftBuild(User $user, Product $kit, float $kitQty, Location $location): KitBuild
    {
        Gate::forUser($user)->authorize('build_kit');

        if (! $kit->is_kit) {
            throw InventoryControlException::notAKit($kit->sku);
        }

        if ($kitQty <= 0) {
            throw InventoryControlException::quantityNotPositive();
        }

        return KitBuild::query()->create([
            'type' => KitBuildType::Build,
            'kit_product_id' => $kit->getKey(),
            'qty' => $kitQty,
            'warehouse_id' => $location->warehouse_id,
            'location_id' => $location->getKey(),
            'state' => KitBuildState::Draft,
            'total_cost_cents' => 0,
            'user_id' => $user->getKey(),
        ]);
    }

    public function build(User $user, Product $kit, float $kitQty, Location $location): KitBuild
    {
        Gate::forUser($user)->authorize('build_kit');

        if (! $kit->is_kit) {
            throw InventoryControlException::notAKit($kit->sku);
        }

        if ($kitQty <= 0) {
            throw InventoryControlException::quantityNotPositive();
        }

        return DB::transaction(function () use ($user, $kit, $kitQty, $location): KitBuild {
            $warehouse = Warehouse::query()->findOrFail($location->warehouse_id);
            $components = $this->componentsOf($kit);

            if ($components->isEmpty()) {
                throw InventoryControlException::noKitComponents($kit->sku);
            }

            $build = KitBuild::query()->create([
                'type' => KitBuildType::Build,
                'kit_product_id' => $kit->getKey(),
                'qty' => $kitQty,
                'warehouse_id' => $warehouse->getKey(),
                'location_id' => $location->getKey(),
                'state' => KitBuildState::Draft,
                'total_cost_cents' => 0,
                'user_id' => $user->getKey(),
            ]);

            $totalCost = 0;
            $earliestExpiry = null;

            foreach ($components as $component) {
                $remaining = $this->baseQtyNeeded($component, $kitQty);

                foreach ($this->fefoBalances($component->component_product_id, $warehouse, lock: true) as $balance) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $take = min($remaining, $this->available($balance));

                    if ($take <= 0) {
                        continue;
                    }

                    $lot = Lot::query()->findOrFail($balance->lot_id);
                    $issue = $this->inventory->issue($user, $lot, Location::query()->findOrFail($balance->location_id), round($take, 4), [
                        'pallet' => $balance->pallet_id,
                        'source' => $build,
                        'notes' => 'Kit build '.$build->number,
                    ], MovementType::KitBuild);

                    KitBuildLine::query()->create([
                        'kit_build_id' => $build->getKey(),
                        'component_product_id' => $component->component_product_id,
                        'lot_id' => $lot->getKey(),
                        'location_id' => $balance->location_id,
                        'qty_base' => round($take, 4),
                        'unit_cost_cents' => (int) $issue->unit_cost_cents,
                    ]);

                    $totalCost += (int) $issue->total_cost_cents;
                    $earliestExpiry = $this->earlier($earliestExpiry, $lot->expires_on);
                    $remaining = round($remaining - $take, 4);
                }

                if ($remaining > 0.00005) {
                    throw InventoryControlException::insufficientComponents($component->component->sku, $remaining);
                }
            }

            $unitCost = (int) round($totalCost / $kitQty);

            $kitLot = $this->inventory->receiveAs(MovementType::KitBuild, $user, $kit, $location, $kitQty, $unitCost, [
                'expires_on' => $earliestExpiry,
                'source' => $build,
                'notes' => 'Kit build '.$build->number,
            ]);

            $build->forceFill([
                'kit_lot_id' => $kitLot->lot_id,
                'total_cost_cents' => $totalCost,
                'state' => KitBuildState::Posted,
                'posted_at' => now(),
            ])->save();

            return $build->refresh();
        });
    }

    /**
     * Takes $qty kits of a posted build apart at a bin: the kit lot is issued and each component returns to its original lot
     * at the cost it left with.
     *
     * @throws InventoryControlException
     */
    public function breakKit(User $user, KitBuild $build, float $qty, Location $location): KitBuild
    {
        Gate::forUser($user)->authorize('break_kit');

        if ($qty <= 0) {
            throw InventoryControlException::quantityNotPositive();
        }

        return DB::transaction(function () use ($user, $build, $qty, $location): KitBuild {
            $original = KitBuild::query()->whereKey($build->getKey())->lockForUpdate()->firstOrFail();

            if ($original->type !== KitBuildType::Build || $original->state !== KitBuildState::Posted || $original->kit_lot_id === null) {
                throw InventoryControlException::invalidState('kit build', $original->state->getLabel());
            }

            $original->load('lines');
            $ratio = $qty / (float) $original->qty;
            $kitLot = Lot::query()->findOrFail($original->kit_lot_id);
            $kit = Product::query()->findOrFail($original->kit_product_id);

            $break = KitBuild::query()->create([
                'type' => KitBuildType::Break,
                'kit_product_id' => $kit->getKey(),
                'qty' => $qty,
                'warehouse_id' => $original->warehouse_id,
                'location_id' => $location->getKey(),
                'kit_lot_id' => $kitLot->getKey(),
                'original_kit_build_id' => $original->getKey(),
                'state' => KitBuildState::Posted,
                'total_cost_cents' => 0,
                'user_id' => $user->getKey(),
                'posted_at' => now(),
            ]);

            $this->inventory->issue($user, $kitLot, $location, $qty, [
                'source' => $break,
                'notes' => 'Kit break '.$break->number,
            ], MovementType::KitBreak);

            $totalReturned = 0;

            foreach ($original->lines as $line) {
                $returnQty = round((float) $line->qty_base * $ratio, 4);

                $this->inventory->adjust($user, Lot::query()->findOrFail($line->lot_id), $location, $returnQty, MovementType::KitBreak, [
                    'unit_cost_cents' => (int) $line->unit_cost_cents,
                    'source' => $break,
                    'notes' => 'Kit break '.$break->number,
                ]);

                KitBuildLine::query()->create([
                    'kit_build_id' => $break->getKey(),
                    'component_product_id' => $line->component_product_id,
                    'lot_id' => $line->lot_id,
                    'location_id' => $location->getKey(),
                    'qty_base' => $returnQty,
                    'unit_cost_cents' => (int) $line->unit_cost_cents,
                ]);

                $totalReturned += (int) round($returnQty * (int) $line->unit_cost_cents);
            }

            $break->forceFill(['total_cost_cents' => $totalReturned])->save();

            return $break->refresh();
        });
    }

    /**
     * @return Collection<int, KitComponent>
     */
    private function componentsOf(Product $kit): Collection
    {
        return KitComponent::query()
            ->where('kit_product_id', $kit->getKey())
            ->with(['component', 'unit'])
            ->orderBy('id')
            ->get();
    }

    /**
     * Base quantity of a component for $kitQty kits: the bill quantity in its unit, times the unit's factor.
     */
    private function baseQtyNeeded(KitComponent $component, float $kitQty): float
    {
        return round((float) $component->qty * (float) $component->unit->factor * $kitQty, 4);
    }

    /**
     * Sellable Available balances of one product in a warehouse, earliest expiry first, then oldest receipt.
     *
     * @return Collection<int, StockBalance>
     */
    private function fefoBalances(int $productId, Warehouse $warehouse, bool $lock = false): Collection
    {
        $query = StockBalance::query()
            ->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->where('stock_balances.product_id', $productId)
            ->where('stock_balances.warehouse_id', $warehouse->getKey())
            ->where('stock_balances.status', StockStatus::Available->value)
            ->where('stock_balances.qty_on_hand', '>', 0)
            ->where('lots.is_on_hold', false)
            ->whereIn('locations.type', array_map(fn (LocationType $type): string => $type->value, LocationType::sellable()))
            ->where('locations.is_frozen', false)
            ->where('locations.is_active', true)
            ->orderByRaw('lots.expires_on IS NULL')
            ->orderBy('lots.expires_on')
            ->orderBy('lots.received_at')
            ->orderBy('stock_balances.id')
            ->select([
                'stock_balances.id',
                'stock_balances.lot_id',
                'stock_balances.location_id',
                'stock_balances.pallet_id',
                'stock_balances.qty_on_hand',
                'stock_balances.qty_reserved',
                'lots.lot_number',
                'lots.expires_on',
            ]);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    private function available(StockBalance $balance): float
    {
        return max(0.0, round((float) $balance->qty_on_hand - (float) $balance->qty_reserved, 4));
    }

    private function earlier(?CarbonImmutable $current, mixed $candidate): ?CarbonImmutable
    {
        if ($candidate === null) {
            return $current;
        }

        $candidate = CarbonImmutable::parse($candidate);

        return $current === null || $candidate->lt($current) ? $candidate : $current;
    }
}
