<x-filament-panels::page>
    @if ($this->receipt === null)
        <x-filament::section heading="Choose an order to receive">
            @if ($this->orders->isEmpty())
                <p class="text-sm text-gray-500">No open purchase orders are waiting for receipt.</p>
            @else
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th class="py-2">PO #</th>
                            <th class="py-2">Vendor</th>
                            <th class="py-2">State</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->orders as $order)
                            <tr class="border-t">
                                <td class="py-2">{{ $order->number }}</td>
                                <td class="py-2">{{ $order->vendor?->legal_name }}</td>
                                <td class="py-2">{{ $order->state->getLabel() }}</td>
                                <td class="py-2 text-right">
                                    <x-filament::button size="sm" wire:click="startReceipt({{ $order->id }})">Start receipt</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @else
        <x-filament::section :heading="'Receipt '.$this->receipt->number.' for '.$this->receipt->purchaseOrder->number">
            <form wire:submit="scan" class="flex flex-wrap items-end gap-3">
                <div class="grow">
                    <label class="text-sm font-medium" for="barcode">Scan item</label>
                    <input id="barcode" type="text" autofocus autocomplete="off" wire:model="barcode"
                        class="fi-input mt-1 block w-full rounded-lg border-gray-300 text-sm" placeholder="Scan the barcode, then press Enter">
                </div>
                <div>
                    <label class="text-sm font-medium" for="scanQuantity">Quantity (units)</label>
                    <input id="scanQuantity" type="number" step="any" min="0" wire:model="scanQuantity"
                        class="fi-input mt-1 block w-32 rounded-lg border-gray-300 text-sm">
                </div>
                <x-filament::button type="submit">Add</x-filament::button>
            </form>
        </x-filament::section>

        <x-filament::section heading="Lines">
            <div class="space-y-6">
                @foreach ($this->receipt->lines as $line)
                    <div class="rounded-lg border p-4">
                        <div class="flex justify-between text-sm">
                            <span class="font-medium">{{ $line->product?->sku }} — {{ $line->product?->name }}</span>
                            <span>{{ $line->uom_qty }} unit(s) = {{ $line->qty_base }} pieces @if ($line->is_unplanned) <em class="text-amber-600">(not on order)</em> @endif</span>
                        </div>

                        <div class="mt-3 grid gap-2 md:grid-cols-4">
                            <input type="text" placeholder="Lot number" wire:model="lotEntries.{{ $line->id }}.lot" class="fi-input rounded-lg border-gray-300 text-sm">
                            <input type="date" wire:model="lotEntries.{{ $line->id }}.expires" class="fi-input rounded-lg border-gray-300 text-sm">
                            <input type="number" step="any" min="0" placeholder="Pieces" wire:model="lotEntries.{{ $line->id }}.qty" class="fi-input rounded-lg border-gray-300 text-sm">
                            <x-filament::button size="sm" wire:click="addLot({{ $line->id }})">Add lot</x-filament::button>
                        </div>

                        <div class="mt-3 flex items-end gap-2">
                            <input type="number" step="any" min="0" placeholder="Damaged pieces" wire:model="damageEntries.{{ $line->id }}" class="fi-input w-40 rounded-lg border-gray-300 text-sm">
                            <x-filament::button size="sm" color="warning" wire:click="recordDamage({{ $line->id }})">Record damage</x-filament::button>
                        </div>

                        @if ($line->lots->isNotEmpty())
                            <ul class="mt-3 list-disc pl-5 text-sm text-gray-600">
                                @foreach ($line->lots as $row)
                                    <li>Lot {{ $row->lot_number ?? 'internal' }} — {{ $row->qty_base }} pieces @if ($row->expires_on) expires {{ $row->expires_on->toDateString() }} @endif</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Damage photo">
            <form wire:submit="attachDamagePhoto" class="flex items-end gap-3">
                <input type="file" accept="image/*" wire:model="damagePhoto" class="text-sm">
                <x-filament::button type="submit">Attach photo</x-filament::button>
            </form>
        </x-filament::section>

        <div class="flex justify-end">
            <x-filament::button color="success" wire:click="confirmReceipt" wire:confirm="Confirm this receipt? Stock will be received.">Confirm receipt</x-filament::button>
        </div>
    @endif
</x-filament::page>
