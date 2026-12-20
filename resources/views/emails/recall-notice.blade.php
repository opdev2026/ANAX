<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Product recall notice {{ $recall->number }}</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; line-height: 1.5;">
    <p>Dear {{ $customer->display_name ?? $customer->business_name ?? 'customer' }},</p>

    <p>We are writing about a product recall, reference <strong>{{ $recall->number }}</strong>.</p>

    <p><strong>Reason:</strong> {{ $recall->reason }}</p>

    <p>You received the following lot number(s) from us:</p>
    <ul>
        @foreach ($lotNumbers as $lotNumber)
            <li>{{ $lotNumber }}</li>
        @endforeach
    </ul>

    <p>Please stop using or selling these products and contact us so we can arrange a return or replacement.</p>

    <p>Thank you for your help and your understanding.</p>
</body>
</html>
