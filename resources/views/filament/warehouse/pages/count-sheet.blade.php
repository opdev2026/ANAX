<x-filament-panels::page>
    <x-filament::section heading="Count">
        <div class="grid gap-4 md:grid-cols-2">
            <label class="text-sm">
                <span class="block mb-1">Open count</span>
                <select wire:model.live="countId" class="fi-input rounded-lg border-gray-300 text-sm w-full">
                    <option value="">Choose a count</option>
                    @foreach ($this->openCounts as $count)
                        <option value="{{ $count->id }}">{{ $count->number }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">
                <span class="block mb-1">Scan bin</span>
                <input type="text" autocomplete="off" wire:model="binCode" wire:keydown.enter="scanBin"
                    class="fi-input rounded-lg border-gray-300 text-sm w-full" placeholder="Scan or type the bin code">
            </label>
        </div>
    </x-filament::section>

    <x-filament::section heading="Bin">
        @if ($countId === null)
            <p class="text-sm text-gray-500">Choose the open count first.</p>
        @elseif ($binId === null)
            <p class="text-sm text-gray-500">Scan a bin to start counting it.</p>
        @elseif (count($this->lines) === 0)
            <p class="text-sm text-gray-500">Nothing is expected in this bin for this count. Use "Found in bin" below if you find something.</p>
        @else
            <table class="w-full text-left text-sm">
                <thead>
                    <tr>
                        <th class="py-2">Product</th>
                        <th class="py-2">Lot</th>
                        <th class="py-2">Pallet</th>
                        <th class="py-2">Status</th>
                        <th class="py-2">Quantity counted</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->lines as $line)
                        <tr class="border-t">
                            <td class="py-2">{{ $line['sku'] }}</td>
                            <td class="py-2">{{ $line['lot'] }}</td>
                            <td class="py-2">{{ $line['pallet'] }}</td>
                            <td class="py-2">{{ $line['status'] }}</td>
                            <td class="py-2">
                                <input type="text" inputmode="decimal" autocomplete="off" wire:model="quantities.{{ $line['id'] }}"
                                    wire:keydown.enter="saveLine({{ $line['id'] }})" class="fi-input rounded-lg border-gray-300 text-sm w-28">
                            </td>
                            <td class="py-2 text-right">
                                <x-filament::button size="sm" wire:click="saveLine({{ $line['id'] }})">Save</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    @if ($countId !== null && $binId !== null)
        <x-filament::section heading="Found in bin">
            <div class="grid gap-4 md:grid-cols-4">
                <input type="text" autocomplete="off" wire:model="newSku" placeholder="SKU" class="fi-input rounded-lg border-gray-300 text-sm">
                <input type="text" autocomplete="off" wire:model="newLot" placeholder="Lot number" class="fi-input rounded-lg border-gray-300 text-sm">
                <input type="text" inputmode="decimal" autocomplete="off" wire:model="newQty" placeholder="Quantity" class="fi-input rounded-lg border-gray-300 text-sm">
                <x-filament::button wire:click="addFound">Record found item</x-filament::button>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
