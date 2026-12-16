<?php

namespace Database\Seeders;

use App\Enums\PriceListType;
use App\Models\PriceList;
use Illuminate\Database\Seeder;

class PriceListSeeder extends Seeder
{
    /**
     * Online falls back to Retail when a product has no online price. Idempotent by name.
     */
    public function run(): void
    {
        PriceList::query()->firstOrCreate(
            ['name' => 'Wholesale'],
            ['type' => PriceListType::Wholesale, 'is_active' => true],
        );

        $retail = PriceList::query()->firstOrCreate(
            ['name' => 'Retail'],
            ['type' => PriceListType::Retail, 'is_active' => true],
        );

        PriceList::query()->firstOrCreate(
            ['name' => 'Online'],
            ['type' => PriceListType::Online, 'is_active' => true, 'parent_price_list_id' => $retail->getKey()],
        );
    }
}
