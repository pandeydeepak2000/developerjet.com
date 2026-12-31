{{-- Shared by the web page, the admin page and the PDF (dompdf: tables, no flex/grid). --}}
<style>
    .inv, .inv * { box-sizing: border-box; }
    .inv { position: relative; overflow: hidden; background: #fff; color: #222; font-family: 'DejaVu Sans', Verdana, Arial, sans-serif; font-size: 12px; line-height: 1.5; }
    .inv table { width: 100%; border-collapse: collapse; border-spacing: 0; table-layout: fixed; margin: 0; background: #fff; }
    .inv td, .inv th { vertical-align: top; color: #222; font-size: 12px; text-align: left; word-wrap: break-word; overflow-wrap: anywhere; }
    .inv img { display: block; width: 190px; height: auto; }
    .inv-ribbon { position: absolute; top: 34px; right: -58px; width: 230px; padding: 9px 0; text-align: center; color: #fff; font-size: 15px; font-weight: bold; letter-spacing: 1px; transform: rotate(45deg); }
    .inv-seller { padding: 96px 0 0 20px; }
    .inv .inv-seller, .inv .inv-right { text-align: right; }
    .inv-box { margin-top: 22px; padding: 12px 14px; background: #efefef; }
    .inv-box strong { font-size: 16px; }
    .inv-to { margin-top: 20px; overflow-wrap: anywhere; word-wrap: break-word; }
    .inv .inv-table { margin-top: 22px; }
    .inv-table td, .inv-table th { padding: 7px 9px; border: 1px solid #ccc; }
    .inv-table th, .inv-table .inv-sum td { background: #efefef; font-weight: bold; }
    .inv-amount { width: 30%; }
    .inv-title { margin-top: 24px; font-size: 14px; font-weight: bold; }
    .inv .inv-title + .inv-table { margin-top: 8px; }
    .inv-notes { margin-top: 22px; overflow-wrap: anywhere; word-wrap: break-word; }
</style>
