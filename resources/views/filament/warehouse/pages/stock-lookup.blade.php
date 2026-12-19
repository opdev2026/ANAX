<x-filament-panels::page>
    <x-filament::section>
        <label class="fi-fo-field-wrp-label text-sm font-medium" for="product">Product</label>
        <select id="product" wire:model.live="productId" class="fi-input mt-1 block w-full rounded-lg border-gray-300 text-sm">
            <option value="">Choose a product</option>
            @foreach ($this->products as $product)
                <option value="{{ $product->id }}">{{ $product->sku }} — {{ $product->name }}</option>
            @endforeach
        </select>
    </x-filament::section>

    @if ($productId !== null)
        <x-filament::section heading="On hand">
            @if ($this->balances->isEmpty())
                <p class="text-sm text-gray-500">No stock on hand for this product in your warehouses.</p>
            @else
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th class="py-2">Location</th>
                            <th class="py-2">Lot</th>
                            <th class="py-2">Pallet</th>
                            <th class="py-2">Status</th>
                            <th class="py-2 text-right">On hand</th>
                            <th class="py-2 text-right">Reserved</th>
                            <th class="py-2 text-right">Available</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->balances as $balance)
                            <tr class="border-t">
                                <td class="py-2">{{ $balance->location?->code }}</td>
                                <td class="py-2">{{ $balance->lot?->lot_number ?? '—' }}</td>
                                <td class="py-2">{{ $balance->pallet?->code ?? '—' }}</td>
                                <td class="py-2">{{ $balance->status?->getLabel() ?? $balance->status?->value }}</td>
                                <td class="py-2 text-right">{{ number_format((float) $balance->qty_on_hand, 2) }}</td>
                                <td class="py-2 text-right">{{ number_format((float) $balance->qty_reserved, 2) }}</td>
                                <td class="py-2 text-right">{{ number_format((float) $balance->qty_available, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
