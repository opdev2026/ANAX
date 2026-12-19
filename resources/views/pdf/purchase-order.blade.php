@php
    $company = app(\App\Settings\CompanySettings::class);
    $lines = $purchaseOrder->lines;
    $isCloseout = $purchaseOrder->type->carriesLotDetails();
    $money = fn (?int $cents): string => \App\Filament\Components\MoneyInput::format($cents);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Purchase order {{ $purchaseOrder->number }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 12px; margin: 24px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .muted { color: #555; }
        .row { display: flex; justify-content: space-between; gap: 24px; }
        .box { border: 1px solid #ccc; padding: 8px; flex: 1; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border-bottom: 1px solid #ddd; padding: 6px 4px; text-align: left; vertical-align: top; }
        th { background: #f4f4f4; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .totals td { border: none; }
        .totals .label { text-align: right; }
        .notes { margin-top: 16px; white-space: pre-line; }
        @media print { body { margin: 0; } .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 12px;">
        <button onclick="window.print()">Print / save as PDF</button>
    </div>

    <div class="row">
        <div>
            <h1>Purchase order {{ $purchaseOrder->number }}@if ($purchaseOrder->revision > 0) (rev. {{ $purchaseOrder->revision }})@endif</h1>
            <div class="muted">{{ $company->legal_name ?? 'Direct Source Distributors' }}</div>
            @if ($company->address)<div class="muted">{{ $company->address }}</div>@endif
            @if ($company->phone)<div class="muted">{{ $company->phone }}</div>@endif
        </div>
        <div class="box">
            <div><strong>Order date:</strong> {{ $purchaseOrder->order_date?->format('m/d/Y') }}</div>
            <div><strong>Expected:</strong> {{ $purchaseOrder->expected_date?->format('m/d/Y') ?? '—' }}</div>
            <div><strong>Type:</strong> {{ $purchaseOrder->type->getLabel() }}</div>
            @if ($purchaseOrder->vendor_reference)<div><strong>Vendor reference:</strong> {{ $purchaseOrder->vendor_reference }}</div>@endif
            @if ($purchaseOrder->paymentTerm)<div><strong>Terms:</strong> {{ $purchaseOrder->paymentTerm->name }}</div>@endif
        </div>
    </div>

    <div class="row" style="margin-top: 16px;">
        <div class="box">
            <strong>Vendor</strong>
            <div>{{ $purchaseOrder->vendor->legal_name }}</div>
        </div>
        <div class="box">
            <strong>Ship to</strong>
            <div>{{ $purchaseOrder->warehouse->name }}</div>
            @if ($purchaseOrder->ship_via)<div><strong>Ship via:</strong> {{ $purchaseOrder->ship_via }}</div>@endif
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Product</th>
                <th>Vendor part</th>
                <th class="num">Qty</th>
                <th>Unit</th>
                <th class="num">Unit cost</th>
                <th class="num">Line total</th>
                @if ($isCloseout)
                    <th>Expires</th>
                    <th>Condition</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line->line_no }}</td>
                    <td>{{ $line->product?->sku }} — {{ $line->product?->name }}</td>
                    <td>{{ $line->vendor_part_number ?? '—' }}</td>
                    <td class="num">{{ rtrim(rtrim(number_format((float) $line->uom_qty, 4, '.', ''), '0'), '.') }}</td>
                    <td>{{ $line->unit?->unitOfMeasure?->name }} ({{ rtrim(rtrim(number_format((float) $line->unit?->factor, 4, '.', ''), '0'), '.') }} pcs)</td>
                    <td class="num">{{ $money($line->unit_cost_cents) }}</td>
                    <td class="num">{{ $money($line->line_total_cents) }}</td>
                    @if ($isCloseout)
                        <td>{{ $line->expected_expires_on?->format('m/d/Y') ?? '—' }}</td>
                        <td>{{ $line->condition ?? '—' }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width: 40%; margin-left: auto;">
        <tr><td class="label">Subtotal</td><td class="num">{{ $money($purchaseOrder->subtotal_cents) }}</td></tr>
        @if ($purchaseOrder->charges->isNotEmpty())
            <tr><td class="label">Expected charges</td><td class="num">{{ $money($purchaseOrder->charges_cents) }}</td></tr>
        @endif
        <tr><td class="label"><strong>Total</strong></td><td class="num"><strong>{{ $money($purchaseOrder->total_cents) }}</strong></td></tr>
        @if ($purchaseOrder->deposit_cents > 0)
            <tr><td class="label">Deposit paid</td><td class="num">{{ $money($purchaseOrder->deposit_cents) }}</td></tr>
        @endif
    </table>

    @if ($purchaseOrder->charges->isNotEmpty())
        <table>
            <thead>
                <tr><th>Expected charge</th><th>Basis</th><th class="num">Estimated</th></tr>
            </thead>
            <tbody>
                @foreach ($purchaseOrder->charges as $charge)
                    <tr>
                        <td>{{ $charge->type->getLabel() }}@if ($charge->description) — {{ $charge->description }}@endif</td>
                        <td>{{ $charge->allocation_basis->getLabel() }}</td>
                        <td class="num">{{ $money($charge->estimated_cents) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (filled($purchaseOrder->notes))
        <div class="notes"><strong>Notes</strong>
{{ $purchaseOrder->notes }}</div>
    @endif
</body>
</html>
