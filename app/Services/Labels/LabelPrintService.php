<?php

namespace App\Services\Labels;

use App\Enums\LabelPrintStatus;
use App\Enums\LabelType;
use App\Enums\ReceiptLineOutcome;
use App\Models\LabelPrintJob;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Queues labels for a printer. Confirming a receipt queues its pallet and carton labels; the warehouse can queue
 * any product, lot, pallet or bin label, and reprint a job.
 */
class LabelPrintService
{
    public function __construct(private LabelRenderer $renderer) {}

    /**
     * Queues one job. The payload keeps the printer commands and the fields they came from.
     *
     * @param  array{title?: ?string, barcode?: ?string, lines?: list<string>}  $fields
     */
    public function queue(?User $requester, LabelType $type, Model $printable, array $fields, int $copies = 1, ?string $printer = null): LabelPrintJob
    {
        $copies = max(1, $copies);

        return LabelPrintJob::query()->create([
            'type' => $type,
            'printable_type' => $printable->getMorphClass(),
            'printable_id' => $printable->getKey(),
            'copies' => $copies,
            'printer' => $printer,
            'payload' => [
                'fields' => $fields,
                'zpl' => $this->renderer->zpl($type, $fields, $copies),
            ],
            'status' => LabelPrintStatus::Queued,
            'requested_by' => $requester?->getKey(),
        ]);
    }

    /**
     * Queues the pallet and carton labels of a receipt. Called inside the confirmation transaction.
     *
     * @return int Labels queued.
     */
    public function queueReceiptLabels(Receipt $receipt, User $user): int
    {
        $receipt->loadMissing(['lines.product', 'lines.unit', 'lines.lots.lot', 'lines.lots.pallet']);

        $queued = 0;

        foreach ($receipt->lines as $line) {
            if ($line->outcome === ReceiptLineOutcome::SetAside || $line->product === null) {
                continue;
            }

            $sku = (string) $line->product->sku;
            $name = (string) $line->product->name;

            foreach ($line->lots as $row) {
                if ($row->pallet === null) {
                    continue;
                }

                $this->queue($user, LabelType::Pallet, $row->pallet, [
                    'title' => $name,
                    'barcode' => $row->pallet->code,
                    'lines' => [
                        "SKU {$sku}",
                        'Lot '.($row->lot_number ?? 'internal'),
                        'Expires '.($row->expires_on?->toDateString() ?? 'n/a'),
                        'Qty '.rtrim(rtrim(number_format((float) $row->qty_base, 4, '.', ''), '0'), '.').' pcs',
                    ],
                ]);
                $queued++;
            }

            $this->queue($user, LabelType::Carton, $line, [
                'title' => $name,
                'barcode' => $sku,
                'lines' => ["SKU {$sku}", 'Unit '.($line->unit?->label ?? 'piece'), 'PO line '.($line->purchase_order_line_id ?? 'unplanned')],
            ], max(1, (int) round((float) $line->uom_qty)));
            $queued++;
        }

        return $queued;
    }

    /**
     * Queues a label for a scanned or chosen record: a product, lot, pallet, bin or internal barcode.
     *
     * @throws \InvalidArgumentException
     */
    public function queueFor(User $user, Model $record, int $copies = 1): LabelPrintJob
    {
        Gate::forUser($user)->authorize('print_labels');

        [$type, $fields] = match (true) {
            $record instanceof Product => [LabelType::Product, $this->productFields($record)],
            $record instanceof Lot => [LabelType::Internal, $this->lotFields($record)],
            $record instanceof Pallet => [LabelType::Pallet, ['title' => 'Pallet', 'barcode' => $record->code, 'lines' => ['Status '.($record->status?->value ?? 'open')]]],
            $record instanceof Location => [LabelType::Bin, ['title' => 'Bin '.$record->code, 'barcode' => $record->barcode ?? $record->code, 'lines' => [(string) $record->type?->getLabel()]]],
            $record instanceof ProductBarcode => [LabelType::Internal, ['title' => 'Internal barcode', 'barcode' => $record->barcode, 'lines' => []]],
            default => throw new \InvalidArgumentException('This record has no label.'),
        };

        return $this->queue($user, $type, $record, $fields, $copies);
    }

    /**
     * Queues the same payload again as a new job.
     */
    public function reprint(User $user, LabelPrintJob $job): LabelPrintJob
    {
        Gate::forUser($user)->authorize('print_labels');

        return LabelPrintJob::query()->create([
            'type' => $job->type,
            'printable_type' => $job->printable_type,
            'printable_id' => $job->printable_id,
            'copies' => $job->copies,
            'printer' => $job->printer,
            'payload' => $job->payload,
            'status' => LabelPrintStatus::Queued,
            'requested_by' => $user->getKey(),
        ]);
    }

    public function markPrinted(User $user, LabelPrintJob $job): LabelPrintJob
    {
        Gate::forUser($user)->authorize('print_labels');

        DB::transaction(fn () => $job->forceFill(['status' => LabelPrintStatus::Printed, 'printed_at' => now()])->save());

        return $job->refresh();
    }

    /**
     * @return array{title: string, barcode: string, lines: list<string>}
     */
    private function productFields(Product $product): array
    {
        $barcode = $product->barcodes()->where('is_primary', true)->value('barcode') ?? $product->sku;

        return ['title' => (string) $product->name, 'barcode' => (string) $barcode, 'lines' => ['SKU '.$product->sku]];
    }

    /**
     * @return array{title: string, barcode: string, lines: list<string>}
     */
    private function lotFields(Lot $lot): array
    {
        $lot->loadMissing('product');

        return [
            'title' => (string) $lot->product?->name,
            'barcode' => (string) $lot->lot_number,
            'lines' => ['Lot '.$lot->lot_number, 'Expires '.($lot->expires_on?->toDateString() ?? 'n/a')],
        ];
    }
}
