<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $doc->invoice->number }}</title>
@include('invoices._styles')
<style>
    @page { size: A4; margin: 0; }
    body { margin: 0; padding: 0; background: #fff; }
    .inv { padding: 34px 40px 20px; font-size: 10.5px; }
    .inv td, .inv th { font-size: 10.5px; }
</style>
</head>
<body>
@include('invoices._paper', ['logo' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/logo-invoice.png')))])
</body>
</html>
