<x-filament-panels::page>
    <x-filament::section heading="Product">
        <div class="grid gap-4 md:grid-cols-4">
            <input type="text" autocomplete="off" wire:model.live.debounce.300ms="sku" placeholder="Product SKU" class="fi-input rounded-lg border-gray-300 text-sm">
            <input type="text" autocomplete="off" wire:model="lotNumber" placeholder="Lot number" class="fi-input rounded-lg border-gray-300 text-sm">
            <input type="text" autocomplete="off" wire:model="binCode" placeholder="Bin" class="fi-input rounded-lg border-gray-300 text-sm">
            <input type="text" autocomplete="off" wire:model="palletCode" placeholder="Pallet (optional)" class="fi-input rounded-lg border-gray-300 text-sm">
        </div>
        <div class="grid gap-4 md:grid-cols-4 mt-4">
            <select wire:model="fromUnitId" class="fi-input rounded-lg border-gray-300 text-sm">
                <option value="">From unit</option>
                @foreach ($this->units as $unit)
                    <option value="{{ $unit->id }}">{{ $unit->unitOfMeasure?->name }} (× {{ $unit->factor }})</option>
                @endforeach
            </select>
            <select wire:model="toUnitId" class="fi-input rounded-lg border-gray-300 text-sm">
                <option value="">To unit</option>
                @foreach ($this->units as $unit)
                    <option value="{{ $unit->id }}">{{ $unit->unitOfMeasure?->name }} (× {{ $unit->factor }})</option>
                @endforeach
            </select>
            <input type="text" inputmode="decimal" autocomplete="off" wire:model="quantity" placeholder="Quantity" class="fi-input rounded-lg border-gray-300 text-sm">
        </div>
        <div class="mt-4 flex gap-2">
            <x-filament::button wire:click="breakUnit">Break into smaller units</x-filament::button>
            <x-filament::button color="gray" wire:click="repack">Repack into a new pallet</x-filament::button>
        </div>
    </x-filament::section>
</x-filament-panels::page>
