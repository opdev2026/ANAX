<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Services\Purchasing\PurchaseOrderService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditPurchaseOrder extends EditRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    /**
     * Lines and charges are not attributes, so they are filled here from the saved rows.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PurchaseOrder $record */
        $record = $this->getRecord();
        $record->loadMissing(['lines', 'charges']);

        $data['lines'] = $record->lines->map(fn ($line): array => [
            'id' => $line->getKey(),
            'product_id' => $line->product_id,
            'product_unit_id' => $line->product_unit_id,
            'uom_qty' => (float) $line->uom_qty,
            'unit_cost_cents' => $line->unit_cost_cents,
            'vendor_part_number' => $line->vendor_part_number,
            'expected_expires_on' => $line->expected_expires_on?->toDateString(),
            'condition' => $line->condition,
            'planned_price_cents' => $line->planned_price_cents,
            'notes' => $line->notes,
        ])->values()->all();

        $data['charges'] = $record->charges->map(fn ($charge): array => [
            'type' => $charge->type->value,
            'description' => $charge->description,
            'vendor_id' => $charge->vendor_id,
            'estimated_cents' => $charge->estimated_cents,
            'allocation_basis' => $charge->allocation_basis->value,
        ])->values()->all();

        return $data;
    }

    /**
     * Only drafts are editable; PurchaseOrderService refuses anything else.
     *
     * @param  PurchaseOrder  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(PurchaseOrderService::class)->update(
            auth()->user(),
            $record,
            Arr::except($data, ['lines', 'charges']),
            array_values($data['lines'] ?? []),
            array_values($data['charges'] ?? []),
        );
    }
}
