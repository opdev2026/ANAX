<?php

namespace Database\Factories;

use App\Enums\KitBuildState;
use App\Enums\KitBuildType;
use App\Models\KitBuild;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KitBuild>
 */
class KitBuildFactory extends Factory
{
    /**
     * @var class-string<KitBuild>
     */
    protected $model = KitBuild::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $warehouse = Warehouse::factory()->create();

        return [
            'type' => KitBuildType::Build,
            'kit_product_id' => Product::factory()->kit(),
            'qty' => 1,
            'warehouse_id' => $warehouse->getKey(),
            'location_id' => Location::factory()->create(['warehouse_id' => $warehouse->getKey()])->getKey(),
            'state' => KitBuildState::Posted,
            'total_cost_cents' => 0,
            'user_id' => User::factory(),
            'posted_at' => now(),
        ];
    }
}
