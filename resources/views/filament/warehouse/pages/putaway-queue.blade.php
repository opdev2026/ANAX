<x-filament-panels::page>
    <x-filament::section>
        @if ($this->tasks->isEmpty())
            <p class="text-sm text-gray-500">No put-away tasks are waiting.</p>
        @else
            <table class="w-full text-left text-sm">
                <thead>
                    <tr>
                        <th class="py-2">Product</th>
                        <th class="py-2">From</th>
                        <th class="py-2">Pieces</th>
                        <th class="py-2">Suggested bin</th>
                        <th class="py-2">Put away to (scan bin)</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->tasks as $task)
                        <tr class="border-t">
                            <td class="py-2">{{ $task->product?->sku }}</td>
                            <td class="py-2">{{ $task->fromLocation?->code }}</td>
                            <td class="py-2">{{ $task->qty_base }}</td>
                            <td class="py-2">{{ $task->suggestedLocation?->code ?? 'None' }}</td>
                            <td class="py-2">
                                <input type="text" autocomplete="off" wire:model="binCodes.{{ $task->id }}" wire:keydown.enter="complete({{ $task->id }})"
                                    class="fi-input rounded-lg border-gray-300 text-sm" placeholder="Scan bin">
                            </td>
                            <td class="py-2 text-right">
                                <x-filament::button size="sm" wire:click="complete({{ $task->id }})">Put away</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-panels::page>
