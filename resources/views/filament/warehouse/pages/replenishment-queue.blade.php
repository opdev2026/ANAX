<x-filament-panels::page>
    <x-filament::section>
        @if ($this->tasks->isEmpty())
            <p class="text-sm text-gray-500">No refill tasks are open.</p>
        @else
            <table class="w-full text-left text-sm">
                <thead>
                    <tr>
                        <th class="py-2">Product</th>
                        <th class="py-2">Pieces</th>
                        <th class="py-2">From (scan bin)</th>
                        <th class="py-2">To pick face (scan)</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->tasks as $task)
                        <tr class="border-t">
                            <td class="py-2">{{ $task->product?->sku }} @if ($task->lot) · {{ $task->lot->lot_number }} @endif</td>
                            <td class="py-2">{{ $task->qty_base }}</td>
                            <td class="py-2">
                                <input type="text" autocomplete="off" wire:model="fromCodes.{{ $task->id }}" placeholder="{{ $task->fromLocation?->code }}"
                                    class="fi-input rounded-lg border-gray-300 text-sm w-32">
                            </td>
                            <td class="py-2">
                                <input type="text" autocomplete="off" wire:model="toCodes.{{ $task->id }}" placeholder="{{ $task->toLocation?->code }}"
                                    class="fi-input rounded-lg border-gray-300 text-sm w-32">
                            </td>
                            <td class="py-2 text-right">
                                <x-filament::button size="sm" wire:click="complete({{ $task->id }})">Complete</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-panels::page>
