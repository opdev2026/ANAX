<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Count sheet {{ $stockCount->number }}</title>
    <style>
        body { font-family: system-ui, sans-serif; font-size: 12px; color: #111; margin: 24px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border-bottom: 1px solid #999; padding: 6px 4px; text-align: left; vertical-align: middle; }
        .box { width: 110px; height: 22px; border: 1px solid #111; }
        @media print { body { margin: 8mm; } }
    </style>
</head>
<body>
    <h1>Count sheet {{ $stockCount->number }}</h1>
    <div>Warehouse #{{ $stockCount->warehouse_id }} · Lines: {{ $lines->count() }}</div>
    <table>
        <thead>
            <tr>
                <th>Bin</th>
                <th>SKU</th>
                <th>Product</th>
                <th>Lot</th>
                <th>Pallet</th>
                <th>Counted</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line->location?->code }}</td>
                    <td>{{ $line->product?->sku }}</td>
                    <td>{{ $line->product?->name }}</td>
                    <td>{{ $line->lot?->lot_number ?? '—' }}</td>
                    <td>{{ $line->pallet?->code ?? '—' }}</td>
                    <td><div class="box"></div></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
