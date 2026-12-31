<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $doc->heading }} · DeveloperJet</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    @include('invoices._styles')
    @include('invoices._screen')
    <style>
        body { margin: 0; padding: 20px 12px 40px; background: #e9edf3; font-family: Verdana, Arial, sans-serif; }
        .inv-bar { display: flex; flex-wrap: wrap; gap: 10px; max-width: 820px; margin: 0 auto 14px; }
        .inv-bar a { padding: 11px 16px; border: 1px solid #c4ccd8; border-radius: 8px; background: #fff; color: #0b1736; font-size: 14px; font-weight: bold; text-decoration: none; }
        .inv-bar a.main { border-color: #1d4ed8; background: #1d4ed8; color: #fff; }
        @media print { .inv-bar { display: none; } body { padding: 0; background: #fff; } }
    </style>
</head>
<body>
    <nav class="inv-bar" aria-label="Invoice actions">
        <a href="{{ route('dashboard.invoices') }}">Back to invoices</a>
        <a href="{{ route('dashboard.invoices.download', $invoice) }}">Download PDF</a>
        @if ($invoice->isUnpaid() && $invoice->order_id)<a class="main" href="{{ route('dashboard.orders.show', $invoice->order_id) }}">Pay now</a>@endif
    </nav>
    <main class="inv-sheet">@include('invoices._paper', ['logo' => asset('images/logo-invoice.png')])</main>
</body>
</html>
