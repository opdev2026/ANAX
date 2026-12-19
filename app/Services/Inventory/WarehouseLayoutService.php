<?php

namespace App\Services\Inventory;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Bin generation and the mandatory system locations of each warehouse.
 */
class WarehouseLayoutService
{
    public const int MAX_LOCATIONS_PER_RUN = 2000;

    /**
     * Mandatory system locations, keyed by code (spec 2.1 step 4).
     *
     * @var array<string, LocationType>
     */
    public const array SYSTEM_LOCATIONS = [
        'RCV' => LocationType::Receiving,
        'QUA' => LocationType::Quarantine,
        'DMG' => LocationType::Damaged,
        'RET' => LocationType::Returns,
        'EXP' => LocationType::Expired,
        'STG-WILLCALL' => LocationType::Staging,
        'STG-DELIVERY' => LocationType::Staging,
        'CTR' => LocationType::Counter,
        'TRANSIT' => LocationType::InTransit,
    ];

    /**
     * Creates any missing system locations of the warehouse. Safe to run again.
     */
    public function ensureSystemLocations(Warehouse $warehouse): void
    {
        foreach (self::SYSTEM_LOCATIONS as $code => $type) {
            Location::query()->firstOrCreate(
                ['warehouse_id' => $warehouse->getKey(), 'code' => $code],
                [
                    'type' => $type,
                    'allowed_status' => $type->defaultStatus(),
                    'is_system' => true,
                    'is_frozen' => false,
                    'is_active' => true,
                    'pick_sequence' => 0,
                ],
            );
        }
    }

    /**
     * Bulk-creates bins from ranges: codes are aisle-rack-level-bin (A-01-02-03). Existing codes are skipped.
     *
     * @param  array{zone_id?: ?int, aisle_from: string, aisle_to: string, rack_from: string, rack_to: string, level_from: string, level_to: string, bin_from: string, bin_to: string, type: LocationType, capacity_pallets?: ?int, capacity_cuft?: ?float, max_weight_lb?: ?float, is_pick_face?: bool}  $range
     * @return array{created: int, skipped: int}
     *
     * @throws InventoryException
     */
    public function generateLocations(User $user, Warehouse $warehouse, array $range): array
    {
        Gate::forUser($user)->authorize('generate_locations');

        $aisles = $this->tokens('aisle', (string) $range['aisle_from'], (string) $range['aisle_to']);
        $racks = $this->tokens('rack', (string) $range['rack_from'], (string) $range['rack_to']);
        $levels = $this->tokens('level', (string) $range['level_from'], (string) $range['level_to']);
        $bins = $this->tokens('bin', (string) $range['bin_from'], (string) $range['bin_to']);

        $total = count($aisles) * count($racks) * count($levels) * count($bins);

        if ($total > self::MAX_LOCATIONS_PER_RUN) {
            throw InventoryException::tooManyLocations(self::MAX_LOCATIONS_PER_RUN);
        }

        /** @var LocationType $type */
        $type = $range['type'];
        $isPickFace = (bool) ($range['is_pick_face'] ?? false);

        return DB::transaction(function () use ($warehouse, $range, $aisles, $racks, $levels, $bins, $type, $isPickFace): array {
            $existing = Location::query()
                ->where('warehouse_id', $warehouse->getKey())
                ->pluck('code')
                ->flip();

            $nextSequence = (int) Location::query()->where('warehouse_id', $warehouse->getKey())->max('pick_sequence') + 1;
            $now = now();
            $rows = [];
            $skipped = 0;

            foreach ($aisles as $aisle) {
                foreach ($racks as $rack) {
                    foreach ($levels as $level) {
                        foreach ($bins as $bin) {
                            $code = implode('-', [$aisle, $rack, $level, $bin]);

                            if ($existing->has($code)) {
                                $skipped++;

                                continue;
                            }

                            $rows[] = [
                                'warehouse_id' => $warehouse->getKey(),
                                'zone_id' => $range['zone_id'] ?? null,
                                'code' => $code,
                                'barcode' => strtoupper($warehouse->code.'-'.$code),
                                'type' => $type->value,
                                'aisle' => $aisle,
                                'rack' => $rack,
                                'level' => $level,
                                'bin' => $bin,
                                'pick_sequence' => $nextSequence++,
                                'is_pick_face' => $isPickFace,
                                'capacity_pallets' => $range['capacity_pallets'] ?? null,
                                'capacity_cuft' => $range['capacity_cuft'] ?? null,
                                'max_weight_lb' => $range['max_weight_lb'] ?? null,
                                'allowed_status' => $type->defaultStatus()->value,
                                'is_system' => false,
                                'is_frozen' => false,
                                'is_active' => true,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                            $existing->put($code, true);
                        }
                    }
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                Location::query()->insert($chunk);
            }

            return ['created' => count($rows), 'skipped' => $skipped];
        });
    }

    /**
     * Expands a from/to pair into tokens. Numbers are zero-padded to two digits (01, 02, ...). Aisles may also be
     * a letter range (A to D).
     *
     * @return list<string>
     *
     * @throws InventoryException
     */
    private function tokens(string $name, string $from, string $to): array
    {
        $from = trim($from);
        $to = trim($to);

        if (ctype_digit($from) && ctype_digit($to)) {
            if ((int) $to < (int) $from) {
                throw InventoryException::invalidRange($name);
            }

            return array_map(fn (int $number): string => sprintf('%02d', $number), range((int) $from, (int) $to));
        }

        if ($name === 'aisle' && preg_match('/^[A-Z]$/i', $from) && preg_match('/^[A-Z]$/i', $to)) {
            $start = ord(strtoupper($from));
            $end = ord(strtoupper($to));

            if ($end < $start) {
                throw InventoryException::invalidRange($name);
            }

            return array_map(fn (int $code): string => chr($code), range($start, $end));
        }

        throw InventoryException::invalidRange($name);
    }
}
