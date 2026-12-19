<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $type }} label</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; }
        .label { width: 4in; height: 2.5in; box-sizing: border-box; padding: 0.2in; border: 1px dashed #999; page-break-after: always; }
        .title { font-size: 16pt; font-weight: bold; }
        .barcode { font-family: monospace; font-size: 22pt; margin: 0.15in 0; letter-spacing: 0.1em; }
        .line { font-size: 11pt; }
        @media print { .label { border: none; } }
    </style>
</head>
<body onload="window.print()">
    @for ($copy = 1; $copy <= $copies; $copy++)
        <div class="label">
            <div class="title">{{ $title }}</div>
            @if ($barcode !== '')
                <div class="barcode">{{ $barcode }}</div>
            @endif
            @foreach ($lines as $line)
                <div class="line">{{ $line }}</div>
            @endforeach
        </div>
    @endfor
</body>
</html>
