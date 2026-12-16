<?php

namespace Database\Seeders;

use App\Models\TaxCategory;
use Illuminate\Database\Seeder;

class TaxCategorySeeder extends Seeder
{
    /**
     * Idempotent: rows the owner edited are left alone.
     */
    public function run(): void
    {
        TaxCategory::query()->firstOrCreate(
            ['code' => 'TAXABLE'],
            ['name' => 'Taxable', 'is_taxable' => true],
        );

        TaxCategory::query()->firstOrCreate(
            ['code' => 'NON_TAXABLE'],
            ['name' => 'Non-taxable', 'is_taxable' => false],
        );
    }
}
