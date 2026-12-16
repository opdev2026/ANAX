<?php

namespace Database\Seeders;

use App\Enums\PaymentTermType;
use App\Models\PaymentTerm;
use Illuminate\Database\Seeder;

/**
 * Standard payment terms. Idempotent by code; existing terms keep the owner's edits.
 */
class PaymentTermSeeder extends Seeder
{
    public function run(): void
    {
        $terms = [
            ['code' => 'COD', 'name' => 'Cash on delivery', 'type' => PaymentTermType::Cod, 'net_days' => 0],
            ['code' => 'PREPAID', 'name' => 'Prepaid', 'type' => PaymentTermType::Prepaid, 'net_days' => 0],
            ['code' => 'NET15', 'name' => 'Net 15', 'type' => PaymentTermType::Net, 'net_days' => 15],
            ['code' => 'NET30', 'name' => 'Net 30', 'type' => PaymentTermType::Net, 'net_days' => 30],
        ];

        foreach ($terms as $term) {
            PaymentTerm::query()->firstOrCreate(
                ['code' => $term['code']],
                [...$term, 'is_active' => true],
            );
        }
    }
}
