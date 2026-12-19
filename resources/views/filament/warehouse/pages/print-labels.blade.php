<x-filament-panels::page>
    <x-filament::section heading="Queue a label">
        <form wire:submit="queueByScan" class="flex items-end gap-3">
            <div class="grow">
                <label class="text-sm font-medium" for="scanCode">Scan product, bin or pallet</label>
                <input id="scanCode" type="text" autofocus autocomplete="off" wire:model="scanCode"
                    class="fi-input mt-1 block w-full rounded-lg border-gray-300 text-sm" placeholder="Scan, then press Enter">
            </div>
            <x-filament::button type="submit">Queue</x-filament::button>
        </form>
    </x-filament::section>

    <x-filament::section heading="Recent jobs">
        @if ($this->jobs->isEmpty())
            <p class="text-sm text-gray-500">No labels have been queued yet.</p>
        @else
            <table class="w-full text-left text-sm">
                <thead>
                    <tr>
                        <th class="py-2">Type</th>
                        <th class="py-2">Status</th>
                        <th class="py-2">Copies</th>
                        <th class="py-2">Queued</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->jobs as $job)
                        <tr class="border-t">
                            <td class="py-2">{{ $job->type?->getLabel() }}</td>
                            <td class="py-2">{{ $job->status?->getLabel() }}</td>
                            <td class="py-2">{{ $job->copies }}</td>
                            <td class="py-2">{{ $job->created_at?->format('Y-m-d H:i') }}</td>
                            <td class="py-2 flex justify-end gap-2">
                                <a class="text-primary-600 underline" href="{{ route('filament.admin.label-print-jobs.html', $job) }}" target="_blank">Open</a>
                                @if ($job->status?->value !== 'printed')
                                    <x-filament::button size="sm" wire:click="markPrinted({{ $job->id }})">Mark printed</x-filament::button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-panels::page>
