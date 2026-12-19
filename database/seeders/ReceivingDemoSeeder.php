<?php

namespace Database\Seeders;

use App\Enums\BarcodeType;
use App\Enums\PurchaseOrderState;
use App\Models\ProductBarcode;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Receiving\ReceivingException;
use App\Services\Receiving\ReceivingService;
use Illuminate\Database\Seeder;

/**
 * A confirmed demo receipt against the first sent demo purchase order: one unit received, lot entered, put-away pending.
 * Skips quietly when the purchasing demo data or an owner is missing.
 */
class ReceivingDemoSeeder extends Seeder
{
    /**
     * Receives one unit of the first sent demo order, leaving its put-away task open.
     */
    public function run(): void
    {
        $order = PurchaseOrder::query()
            ->where('state', PurchaseOrderState::Sent->value)
            ->with('lines.unit')
            ->orderBy('id')
            ->first();

        $owner = User::role('owner')->orderBy('id')->first();

        if ($order === null || $order->lines->isEmpty() || $owner === null) {
            return;
        }

        $unit = $order->lines->first()->unit;

        $barcode = ProductBarcode::query()->where('product_unit_id', $unit->getKey())->first()
            ?? ProductBarcode::query()->create([
                'product_unit_id' => $unit->getKey(),
                'barcode' => 'DEMO'.$unit->getKey().'-'.$unit->product_id,
                'type' => BarcodeType::Internal,
                'is_primary' => false,
            ]);

        $service = app(ReceivingService::class);

        try {
            $receipt = $service->startReceipt($owner, $order, ['vendor_packing_slip' => 'DEMO-PACKING-SLIP']);
            $line = $service->scanItem($owner, $receipt, $barcode->barcode, 1);
            $service->addLot($owner, $line, (float) $line->qty_base, 'DEMO-LOT-1', now()->addYear());
            $service->confirm($owner, $receipt);
        } catch (ReceivingException) {
            return;
        }
    }
}
