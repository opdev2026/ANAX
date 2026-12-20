<x-filament-panels::page>
    @php
        $summary = $this->summary;
        $money = fn (?int $cents): string => \App\Filament\Components\MoneyInput::format($cents);
    @endphp

    <div class="grid gap-6 md:grid-cols-2">
        <x-filament::section heading="Stock by stage">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left">
                        <th class="py-1">Stage</th>
                        <th class="py-1 text-right">Qty</th>
                        @if ($this->canSeeValue())
                            <th class="py-1 text-right">Value</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($summary['stages'] as $row)
                        <tr>
                            <td class="py-1">{{ $row['stage']->getLabel() }}</td>
                            <td class="py-1 text-right">{{ number_format($row['qty'], 2) }}</td>
                            @if ($this->canSeeValue())
                                <td class="py-1 text-right">{{ $money($row['value_cents']) }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-2 text-gray-500">No stock on hand.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-filament::section>

        <x-filament::section heading="Aging (qty on hand)">
            <table class="w-full text-sm">
                <tbody>
                    @foreach (\App\Enums\AgingBucket::cases() as $bucket)
                        <tr>
                            <td class="py-1">{{ $bucket->getLabel() }}</td>
                            <td class="py-1 text-right">{{ number_format($summary['aging'][$bucket->value] ?? 0, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    </div>

    <x-filament::section heading="Expiring in the next 30 days" class="mt-6">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left">
                    <th class="py-1">Lot</th>
                    <th class="py-1">Product</th>
                    <th class="py-1">Expires</th>
                    <th class="py-1 text-right">Qty on hand</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($summary['expiring'] as $lot)
                    <tr>
                        <td class="py-1">{{ $lot->lot_number }}</td>
                        <td class="py-1">{{ $lot->product?->name }}</td>
                        <td class="py-1">{{ $lot->expires_on?->toDateString() }}</td>
                        <td class="py-1 text-right">{{ number_format((float) $lot->stock_qty, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-2 text-gray-500">Nothing expires in the next 30 days.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-filament::section>

    <x-filament::section heading="Slow movers" class="mt-6">
        <p class="text-sm">{{ $summary['slow_movers'] }} product(s) have not sold within the slow-moving window.</p>
    </x-filament::section>
</x-filament::page>
