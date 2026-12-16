<?php

namespace Database\Seeders;

use App\Enums\UnitCode;
use App\Models\UnitOfMeasure;
use Illuminate\Database\Seeder;

class UnitOfMeasureSeeder extends Seeder
{
    /**
     * Piece is the base unit every product is stocked in. Custom is for ad-hoc units added by the owner.
     *
     * @var array<string, array{name: string, abbreviation: string, is_base: bool}>
     */
    public const array DEFINITIONS = [
        'piece' => ['name' => 'Piece', 'abbreviation' => 'pc', 'is_base' => true],
        'package' => ['name' => 'Package', 'abbreviation' => 'pkg', 'is_base' => false],
        'dozen' => ['name' => 'Dozen', 'abbreviation' => 'doz', 'is_base' => false],
        'carton' => ['name' => 'Carton', 'abbreviation' => 'ctn', 'is_base' => false],
        'pallet' => ['name' => 'Pallet', 'abbreviation' => 'plt', 'is_base' => false],
    ];

    /**
     * Idempotent: existing rows (and any edits the owner made to them) are kept.
     */
    public function run(): void
    {
        foreach (self::DEFINITIONS as $code => $definition) {
            UnitOfMeasure::query()->firstOrCreate(
                ['code' => UnitCode::from($code)->value],
                $definition,
            );
        }
    }
}
