<x-filament-panels::page>
    <x-filament::section heading="Build a kit">
        <div class="grid gap-4 md:grid-cols-3">
            <input type="text" autocomplete="off" wire:model.live.debounce.300ms="kitSku" placeholder="Kit SKU" class="fi-input rounded-lg border-gray-300 text-sm">
            <input type="text" autocomplete="off" wire:model.live.debounce.300ms="binCode" placeholder="Bin" class="fi-input rounded-lg border-gray-300 text-sm">
            <input type="text" inputmode="decimal" autocomplete="off" wire:model.live.debounce.300ms="quantity" placeholder="Kits" class="fi-input rounded-lg border-gray-300 text-sm">
        </div>

        @if (count($this->preview) > 0)
            <table class="w-full text-left text-sm mt-4">
                <thead>
                    <tr>
                        <th class="py-2">Component</th>
                        <th class="py-2">Needed</th>
                        <th class="py-2">Short</th>
                        <th class="py-2">Picks (earliest expiry first)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->preview as $row)
                        <tr class="border-t">
                            <td class="py-2">{{ $row['component'] }}</td>
                            <td class="py-2">{{ $row['needed'] }}</td>
                            <td class="py-2">{{ $row['short'] }}</td>
                            <td class="py-2">
                                @foreach ($row['picks'] as $pick)
                                    <div>{{ $pick['qty'] }} from lot {{ $pick['lot'] }} in {{ $pick['bin'] }}@if ($pick['expires']) (expires {{ $pick['expires'] }})@endif</div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="mt-4">
            <x-filament::button wire:click="build">Build</x-filament::button>
        </div>
    </x-filament::section>

    <x-filament::section heading="Break a build">
        <div class="grid gap-4 md:grid-cols-3">
            <select wire:model="buildId" class="fi-input rounded-lg border-gray-300 text-sm">
                <option value="">Choose a build</option>
                @foreach ($this->postedBuilds as $build)
                    <option value="{{ $build->id }}">{{ $build->number }} · {{ $build->kitProduct?->sku }} × {{ $build->qty }}</option>
                @endforeach
            </select>
            <input type="text" autocomplete="off" wire:model="binCode" placeholder="Bin" class="fi-input rounded-lg border-gray-300 text-sm">
            <input type="text" inputmode="decimal" autocomplete="off" wire:model="quantity" placeholder="Kits to break" class="fi-input rounded-lg border-gray-300 text-sm">
        </div>
        <div class="mt-4">
            <x-filament::button color="gray" wire:click="breakKit">Break</x-filament::button>
        </div>
    </x-filament::section>
</x-filament-panels::page>
