<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the foundation data and a local owner account for development.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            ApprovalRulesSeeder::class,
            ReasonCodeSeeder::class,
            DocumentSequenceSeeder::class,
            UnitOfMeasureSeeder::class,
            TaxCategorySeeder::class,
            PriceListSeeder::class,
        ]);

        $owner = User::query()->firstOrCreate(
            ['email' => 'owner@example.test'],
            [
                'name' => 'Local Owner',
                'password' => 'password',
                'status' => UserStatus::Active,
            ],
        );

        $owner->syncRoles(['owner']);

        $this->call([
            PaymentTermSeeder::class,
            PartiesDemoSeeder::class,
            InventoryReferenceSeeder::class,
            InventoryDemoSeeder::class,
            PurchasingDemoSeeder::class,
            ReceivingDemoSeeder::class,
            InventoryControlReferenceSeeder::class,
            ExpiryCloseoutReferenceSeeder::class,
            InventoryControlDemoSeeder::class,
            ExpiryCloseoutDemoSeeder::class,
        ]);
    }
}
