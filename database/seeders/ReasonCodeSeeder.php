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
     * @var array<string, list<array{code: string, name: string, requires_photo?: bool}>>
     */
    private const array DEFAULTS = [
        'adjustment' => [
            ['code' => 'DAMAGE', 'name' => 'Damaged stock'],
            ['code' => 'THEFT', 'name' => 'Suspected theft'],
            ['code' => 'FOUND', 'name' => 'Found stock'],
            ['code' => 'EXPIRY', 'name' => 'Expired stock written off'],
            ['code' => 'SAMPLE', 'name' => 'Sample'],
            ['code' => 'INTERNAL_USE', 'name' => 'Internal use'],
            ['code' => 'COUNT_VARIANCE', 'name' => 'Count variance'],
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
            ['code' => 'EXPIRED', 'name' => 'Expired product', 'requires_photo' => true],
            ['code' => 'DAMAGED', 'name' => 'Damaged beyond use', 'requires_photo' => true],
            ['code' => 'DONATION', 'name' => 'Donation'],
            ['code' => 'SAMPLE', 'name' => 'Sample'],
            ['code' => 'INTERNAL_USE', 'name' => 'Internal use'],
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
                    ['name' => $code['name'], 'requires_photo' => $code['requires_photo'] ?? false, 'is_active' => true],
                );
            }
        }
    }
}
