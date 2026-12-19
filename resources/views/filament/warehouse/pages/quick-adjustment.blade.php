<x-filament-panels::page>
    <x-filament::section heading="Adjust stock">
        <form wire:submit="submit" class="grid gap-4 md:grid-cols-2">
            <label class="text-sm">
                <span class="block mb-1">Bin</span>
                <input type="text" autocomplete="off" wire:model="binCode" class="fi-input rounded-lg border-gray-300 text-sm w-full" placeholder="Scan the bin">
            </label>
            <label class="text-sm">
                <span class="block mb-1">Product SKU</span>
                <input type="text" autocomplete="off" wire:model="sku" class="fi-input rounded-lg border-gray-300 text-sm w-full" placeholder="Scan the product">
            </label>
            <label class="text-sm">
                <span class="block mb-1">Lot number</span>
                <input type="text" autocomplete="off" wire:model="lotNumber" class="fi-input rounded-lg border-gray-300 text-sm w-full">
            </label>
            <label class="text-sm">
                <span class="block mb-1">Change (base units, negative removes)</span>
                <input type="text" inputmode="decimal" autocomplete="off" wire:model="change" class="fi-input rounded-lg border-gray-300 text-sm w-full">
            </label>
            <label class="text-sm">
                <span class="block mb-1">Reason</span>
                <select wire:model="reasonCodeId" class="fi-input rounded-lg border-gray-300 text-sm w-full">
                    <option value="">Choose a reason</option>
                    @foreach ($this->reasons as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">
                <span class="block mb-1">Note</span>
                <input type="text" autocomplete="off" wire:model="note" class="fi-input rounded-lg border-gray-300 text-sm w-full">
            </label>
            <label class="text-sm md:col-span-2">
                <span class="block mb-1">Photo (optional)</span>
                <input type="file" accept="image/*" wire:model="photo" class="text-sm">
            </label>
            <div class="md:col-span-2">
                <x-filament::button type="submit">Send for approval</x-filament::button>
            </div>
        </form>
    </x-filament::section>
</x-filament-panels::page>
