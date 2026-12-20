<?php

namespace App\Services\Trace;

use App\Contracts\Trace\HasTraceCustomer;
use App\Enums\MovementType;
use App\Models\Customer;
use App\Models\DisposalLine;
use App\Models\KitBuild;
use App\Models\KitBuildLine;
use App\Models\Lot;
use App\Models\ReceiptLineLot;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Traces a lot in both directions. Backward: receipts, purchase orders and vendors, and the component lots of a kit lot.
 * Forward: the customers who received the lot, through the movement ledger and each document's HasTraceCustomer, plus the
 * kit builds and disposals that consumed it. Reads only: nothing here writes stock.
 */
class LotTraceService
{
    /** Movement types that send goods to a document a customer may hold. */
    public const array CUSTOMER_MOVEMENT_TYPES = [
        MovementType::Pick,
        MovementType::Shipment,
        MovementType::PosSale,
    ];

    /**
     * @return array{
     *     lot: Lot,
     *     backward: array{receipts: list<array<string, mixed>>, kit_components: list<array<string, mixed>>},
     *     forward: array{customers: list<array<string, mixed>>, kit_builds: list<array<string, mixed>>, disposals: list<array<string, mixed>>}
     * }
     */
    public function trace(Lot $lot): array
    {
        return [
            'lot' => $lot,
            'backward' => [
                'receipts' => $this->receipts($lot),
                'kit_components' => $this->kitComponents($lot),
            ],
            'forward' => [
                'customers' => $this->customersReceived($lot),
                'kit_builds' => $this->kitBuildsConsuming($lot),
                'disposals' => $this->disposalsOf($lot),
            ],
        ];
    }

    /**
     * Every customer who received this lot through a document that implements HasTraceCustomer, with the quantity and
     * date, one row per movement. Anonymous sales are left out.
     *
     * @return list<array{movement_id: int, qty: float, occurred_at: ?string, customer_id: int, customer_name: ?string, document_label: string, invoice_id: ?int}>
     */
    public function customersReceived(Lot $lot): array
    {
        $movements = StockMovement::query()
            ->where('lot_id', $lot->getKey())
            ->whereIn('type', array_map(fn (MovementType $type): string => $type->value, self::CUSTOMER_MOVEMENT_TYPES))
            ->whereNotNull('source_type')
            ->whereNotNull('source_id')
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get(['id', 'qty', 'occurred_at', 'source_type', 'source_id']);

        $documents = $this->traceableDocuments($movements);

        $rows = collect();

        foreach ($movements as $movement) {
            $document = $documents->get($movement->source_type.':'.$movement->source_id);

            if (! $document instanceof HasTraceCustomer || $document->traceCustomerId() === null) {
                continue;
            }

            $rows->push([
                'movement_id' => (int) $movement->getKey(),
                'qty' => (float) $movement->qty,
                'occurred_at' => $movement->occurred_at?->toDateTimeString(),
                'customer_id' => $document->traceCustomerId(),
                'customer_name' => null,
                'document_label' => $document->traceDocumentLabel(),
                'invoice_id' => $document->traceInvoiceId(),
            ]);
        }

        $names = Customer::query()
            ->whereIn('id', $rows->pluck('customer_id')->unique()->values())
            ->get(['id', 'display_name', 'business_name', 'first_name', 'last_name'])
            ->keyBy('id');

        return $rows
            ->map(fn (array $row): array => [...$row, 'customer_name' => $this->customerName($names->get($row['customer_id']))])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function receipts(Lot $lot): array
    {
        return ReceiptLineLot::query()
            ->where('lot_id', $lot->getKey())
            ->with(['receiptLine.receipt.purchaseOrder', 'receiptLine.receipt.vendor'])
            ->get()
            ->map(function (ReceiptLineLot $receiptLot): array {
                $receipt = $receiptLot->receiptLine?->receipt;

                return [
                    'receipt_id' => $receipt?->getKey(),
                    'receipt_number' => $receipt?->number,
                    'purchase_order_number' => $receipt?->purchaseOrder?->number,
                    'vendor_name' => $receipt?->vendor?->legal_name ?? $receipt?->vendor?->dba_name,
                    'received_at' => $receipt?->received_at?->toDateTimeString(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Component lots a kit lot was built from.
     *
     * @return list<array<string, mixed>>
     */
    private function kitComponents(Lot $lot): array
    {
        $builds = KitBuild::query()->where('kit_lot_id', $lot->getKey())->pluck('number', 'id');

        if ($builds->isEmpty()) {
            return [];
        }

        return KitBuildLine::query()
            ->whereIn('kit_build_id', $builds->keys())
            ->with('lot')
            ->orderBy('id')
            ->get()
            ->map(fn (KitBuildLine $line): array => [
                'kit_build_number' => $builds->get($line->kit_build_id),
                'component_lot_id' => $line->lot_id,
                'component_lot_number' => $line->lot?->lot_number,
                'qty_base' => (float) $line->qty_base,
            ])
            ->values()
            ->all();
    }

    /**
     * Kit builds that used this lot as a component.
     *
     * @return list<array<string, mixed>>
     */
    private function kitBuildsConsuming(Lot $lot): array
    {
        return KitBuildLine::query()
            ->where('lot_id', $lot->getKey())
            ->with('kitBuild')
            ->orderBy('id')
            ->get()
            ->map(fn (KitBuildLine $line): array => [
                'kit_build_id' => $line->kit_build_id,
                'kit_build_number' => $line->kitBuild?->number,
                'qty_base' => (float) $line->qty_base,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function disposalsOf(Lot $lot): array
    {
        return DisposalLine::query()
            ->where('lot_id', $lot->getKey())
            ->with('disposal')
            ->orderBy('id')
            ->get()
            ->map(fn (DisposalLine $line): array => [
                'disposal_id' => $line->disposal_id,
                'disposal_number' => $line->disposal?->number,
                'type' => $line->disposal?->type?->value,
                'qty_base' => (float) $line->qty_base,
            ])
            ->values()
            ->all();
    }

    /**
     * Loads the source documents of the movements, one query per document type, keyed "type:id".
     *
     * @param  Collection<int, StockMovement>  $movements
     * @return Collection<string, Model>
     */
    private function traceableDocuments(Collection $movements): Collection
    {
        return $movements
            ->groupBy('source_type')
            ->flatMap(function (Collection $rows, string $type): array {
                $class = Relation::getMorphedModel($type) ?? $type;

                if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                    return [];
                }

                if (! in_array(HasTraceCustomer::class, class_implements($class) ?: [], true)) {
                    return [];
                }

                return $class::query()
                    ->whereIn('id', $rows->pluck('source_id')->unique()->values())
                    ->get()
                    ->mapWithKeys(fn (Model $document): array => ["{$type}:{$document->getKey()}" => $document])
                    ->all();
            });
    }

    private function customerName(?Customer $customer): ?string
    {
        if ($customer === null) {
            return null;
        }

        return $customer->display_name
            ?? $customer->business_name
            ?? trim(($customer->first_name ?? '').' '.($customer->last_name ?? ''));
    }
}
