<x-filament-panels::page>
    <x-filament::section heading="Lot">
        <select wire:model.live="lotId" class="fi-input block w-full rounded-lg border-gray-300 text-sm">
            <option value="">Choose a lot…</option>
            @foreach ($this->lotOptions as $option)
                <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
            @endforeach
        </select>
    </x-filament::section>

    @if ($this->trace)
        @php $trace = $this->trace; @endphp

        <div class="grid gap-6 md:grid-cols-2 mt-6">
            <x-filament::section heading="Backward: where it came from">
                <h4 class="font-semibold text-sm">Receipts</h4>
                <ul class="text-sm list-disc ps-5">
                    @forelse ($trace['backward']['receipts'] as $row)
                        <li>{{ $row['receipt_number'] ?? '—' }} · PO {{ $row['purchase_order_number'] ?? '—' }} · {{ $row['vendor_name'] ?? '—' }} · {{ $row['received_at'] ?? '' }}</li>
                    @empty
                        <li class="text-gray-500">No receipt on record.</li>
                    @endforelse
                </ul>
                <h4 class="font-semibold text-sm mt-4">Kit components</h4>
                <ul class="text-sm list-disc ps-5">
                    @forelse ($trace['backward']['kit_components'] as $row)
                        <li>{{ $row['kit_build_number'] ?? '—' }} · component lot {{ $row['component_lot_number'] ?? '—' }} · {{ number_format($row['qty_base'], 2) }}</li>
                    @empty
                        <li class="text-gray-500">Not built from kit components.</li>
                    @endforelse
                </ul>
            </x-filament::section>

            <x-filament::section heading="Forward: where it went">
                <h4 class="font-semibold text-sm">Customers</h4>
                <ul class="text-sm list-disc ps-5">
                    @forelse ($trace['forward']['customers'] as $row)
                        <li>{{ $row['customer_name'] ?? '—' }} · {{ $row['document_label'] }} · {{ number_format($row['qty'], 2) }} · {{ $row['occurred_at'] ?? '' }}</li>
                    @empty
                        <li class="text-gray-500">No customer has received this lot.</li>
                    @endforelse
                </ul>
                <h4 class="font-semibold text-sm mt-4">Kit builds that used it</h4>
                <ul class="text-sm list-disc ps-5">
                    @forelse ($trace['forward']['kit_builds'] as $row)
                        <li>{{ $row['kit_build_number'] ?? '—' }} · {{ number_format($row['qty_base'], 2) }}</li>
                    @empty
                        <li class="text-gray-500">Not used in a kit build.</li>
                    @endforelse
                </ul>
                <h4 class="font-semibold text-sm mt-4">Disposals</h4>
                <ul class="text-sm list-disc ps-5">
                    @forelse ($trace['forward']['disposals'] as $row)
                        <li>{{ $row['disposal_number'] ?? '—' }} · {{ $row['type'] ?? '—' }} · {{ number_format($row['qty_base'], 2) }}</li>
                    @empty
                        <li class="text-gray-500">Not disposed of.</li>
                    @endforelse
                </ul>
            </x-filament::section>
        </div>
    @endif
</x-filament::page>
