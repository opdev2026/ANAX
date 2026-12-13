<?php

namespace Database\Seeders;

use App\Enums\ReasonCodeType;
use App\Models\ReasonCode;
use Illuminate\Database\Seeder;

class ReasonCodeSeeder extends Seeder
{
    /**
     * A few defaults per reason type. The owner can add or edit more.
     *
     * @var array<string, list<array{code: string, name: string}>>
     */
    private const array DEFAULTS = [
        'adjustment' => [
            ['code' => 'DAMAGE', 'name' => 'Damaged stock'],
            ['code' => 'THEFT', 'name' => 'Suspected theft'],
            ['code' => 'FOUND', 'name' => 'Found stock'],
        ],
        'return' => [
            ['code' => 'DEFECTIVE', 'name' => 'Defective product'],
            ['code' => 'CHANGED_MIND', 'name' => 'Customer changed mind'],
        ],
        'void' => [
            ['code' => 'ENTRY_ERROR', 'name' => 'Entry error'],
            ['code' => 'DUPLICATE', 'name' => 'Duplicate document'],
        ],
        'refund' => [
            ['code' => 'OVERCHARGE', 'name' => 'Customer overcharged'],
        ],
        'disposal' => [
            ['code' => 'EXPIRED', 'name' => 'Expired product'],
        ],
        'price_override' => [
            ['code' => 'PRICE_MATCH', 'name' => 'Price match'],
        ],
        'pay_out' => [
            ['code' => 'SUPPLIES', 'name' => 'Store supplies'],
        ],
        'lot_override' => [
            ['code' => 'MANUAL_LOT', 'name' => 'Manual lot selection'],
        ],
        'rejection' => [
            ['code' => 'QUALITY', 'name' => 'Quality issue'],
            ['code' => 'SHORT_DATED', 'name' => 'Too short shelf life'],
        ],
    ];

    public function run(): void
    {
        foreach (self::DEFAULTS as $type => $codes) {
            foreach ($codes as $code) {
                ReasonCode::query()->firstOrCreate(
                    ['type' => ReasonCodeType::from($type)->value, 'code' => $code['code']],
                    ['name' => $code['name'], 'requires_photo' => false, 'is_active' => true],
                );
            }
        }
    }
}
