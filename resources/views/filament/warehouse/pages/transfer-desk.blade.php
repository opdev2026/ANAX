<x-filament-panels::page>
    <x-filament::section heading="Ship">
        @if ($this->toShip->isEmpty())
            <p class="text-sm text-gray-500">No transfers waiting to ship.</p>
        @else
            <table class="w-full text-left text-sm">
                <thead>
                    <tr>
                        <th class="py-2">Transfer</th>
                        <th class="py-2">Lines</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->toShip as $transfer)
                        <tr class="border-t">
                            <td class="py-2">{{ $transfer->number }} · {{ $transfer->type->getLabel() }}</td>
                            <td class="py-2">{{ $transfer->lines->map(fn ($line) => $line->product?->sku.' × '.$line->qty_sent)->implode(', ') }}</td>
                            <td class="py-2 text-right">
                                <x-filament::button size="sm" wire:click="ship({{ $transfer->id }})">Ship</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    <x-filament::section heading="Receive">
        @if ($this->toReceive->isEmpty())
            <p class="text-sm text-gray-500">Nothing is in transit to this warehouse.</p>
        @else
            @foreach ($this->toReceive as $transfer)
                <div class="mb-6 border-t pt-4">
                    <p class="font-medium text-sm mb-2">{{ $transfer->number }}</p>
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th class="py-2">Product</th>
                                <th class="py-2">Sent</th>
                                <th class="py-2">Put away to (scan bin)</th>
                                <th class="py-2">Received</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($transfer->lines as $line)
                                <tr class="border-t">
                                    <td class="py-2">{{ $line->product?->sku }}</td>
                                    <td class="py-2">{{ $line->qty_sent }}</td>
                                    <td class="py-2">
                                        <input type="text" autocomplete="off" wire:model="binCodes.{{ $line->id }}" class="fi-input rounded-lg border-gray-300 text-sm">
                                    </td>
                                    <td class="py-2">
                                        <input type="text" inputmode="decimal" autocomplete="off" wire:model="receivedQty.{{ $line->id }}"
                                            placeholder="{{ $line->qty_sent }}" class="fi-input rounded-lg border-gray-300 text-sm w-28">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="mt-2 text-right">
                        <x-filament::button size="sm" wire:click="receive({{ $transfer->id }})">Receive</x-filament::button>
                    </div>
                </div>
            @endforeach
        @endif
    </x-filament::section>
</x-filament-panels::page>
