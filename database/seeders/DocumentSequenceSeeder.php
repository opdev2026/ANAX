<?php

namespace Database\Seeders;

use App\Models\DocumentSequence;
use Illuminate\Database\Seeder;

class DocumentSequenceSeeder extends Seeder
{
    /**
     * Document types and prefixes shared by every module.
     *
     * @var array<string, string>
     */
    private const array PREFIXES = [
        'purchase_order' => 'PO',
        'receipt' => 'RC',
        'sales_order' => 'SO',
        'invoice' => 'INV',
        'payment' => 'PAY',
        'return' => 'RTN',
        'transfer' => 'TR',
        'stock_adjustment' => 'ADJ',
        'stock_count' => 'CNT',
        'register_shift' => 'SH',
        'journal_entry' => 'JE',
    ];

    public function run(): void
    {
        foreach (self::PREFIXES as $documentType => $prefix) {
            DocumentSequence::query()->firstOrCreate(
                ['document_type' => $documentType],
                [
                    'prefix' => $prefix,
                    'next_number' => 1,
                    'padding' => 6,
                    'reset_yearly' => true,
                    'current_year' => now()->year,
                ],
            );
        }
    }
}
