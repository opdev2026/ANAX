<?php

namespace App\Services\Inventory;

use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV exports of stock views. Cost columns are dropped for users without view_cost, so an export never carries
 * a value the viewer could not see on screen.
 */
class StockExportService
{
    /**
     * @param  list<array{label: string, value: callable(mixed): mixed, cost: bool}>  $columns
     * @param  iterable<mixed>  $rows
     */
    public function csv(User $user, string $filename, array $columns, iterable $rows): StreamedResponse
    {
        $visible = array_values(array_filter(
            $columns,
            fn (array $column): bool => ! $column['cost'] || $user->can('view_cost'),
        ));

        return response()->streamDownload(function () use ($visible, $rows): void {
            $output = fopen('php://output', 'w');

            fputcsv($output, array_column($visible, 'label'));

            foreach ($rows as $row) {
                fputcsv($output, array_map(fn (array $column): mixed => ($column['value'])($row), $visible));
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Columns of the stock on hand view (one row per balance).
     *
     * @return list<array{label: string, value: callable(mixed): mixed, cost: bool}>
     */
    public function stockOnHandColumns(): array
    {
        return [
            ['label' => 'Product SKU', 'value' => fn ($balance) => $balance->product?->sku, 'cost' => false],
            ['label' => 'Product', 'value' => fn ($balance) => $balance->product?->name, 'cost' => false],
            ['label' => 'Lot', 'value' => fn ($balance) => $balance->lot?->lot_number, 'cost' => false],
            ['label' => 'Location', 'value' => fn ($balance) => $balance->location?->code, 'cost' => false],
            ['label' => 'Status', 'value' => fn ($balance) => $balance->status?->value, 'cost' => false],
            ['label' => 'On hand', 'value' => fn ($balance) => $balance->qty_on_hand, 'cost' => false],
            ['label' => 'Reserved', 'value' => fn ($balance) => $balance->qty_reserved, 'cost' => false],
            ['label' => 'Available', 'value' => fn ($balance) => $balance->qty_available, 'cost' => false],
            ['label' => 'Unit cost', 'value' => fn ($balance) => $balance->lot?->unit_cost_cents, 'cost' => true],
            ['label' => 'Value', 'value' => fn ($balance) => $balance->lot === null ? null : round((float) $balance->qty_on_hand * (int) $balance->lot->unit_cost_cents), 'cost' => true],
        ];
    }

    /**
     * Columns of the movement ledger view (one row per ledger row).
     *
     * @return list<array{label: string, value: callable(mixed): mixed, cost: bool}>
     */
    public function movementColumns(): array
    {
        return [
            ['label' => 'Movement ID', 'value' => fn ($movement) => $movement->getKey(), 'cost' => false],
            ['label' => 'Occurred at', 'value' => fn ($movement) => $movement->occurred_at?->toDateTimeString(), 'cost' => false],
            ['label' => 'Type', 'value' => fn ($movement) => $movement->type?->value, 'cost' => false],
            ['label' => 'Product SKU', 'value' => fn ($movement) => $movement->product?->sku, 'cost' => false],
            ['label' => 'Lot', 'value' => fn ($movement) => $movement->lot?->lot_number, 'cost' => false],
            ['label' => 'From', 'value' => fn ($movement) => $movement->fromLocation?->code, 'cost' => false],
            ['label' => 'To', 'value' => fn ($movement) => $movement->toLocation?->code, 'cost' => false],
            ['label' => 'Qty', 'value' => fn ($movement) => $movement->qty, 'cost' => false],
            ['label' => 'User', 'value' => fn ($movement) => $movement->user?->name, 'cost' => false],
            ['label' => 'Unit cost', 'value' => fn ($movement) => $movement->unit_cost_cents, 'cost' => true],
            ['label' => 'Total cost', 'value' => fn ($movement) => $movement->total_cost_cents, 'cost' => true],
        ];
    }
}
