{{-- $doc: App\Support\InvoiceDocument, $logo: image source. --}}
<div class="inv">
    <div class="inv-ribbon" style="background: {{ $doc->ribbonColor }};">{{ $doc->ribbon }}</div>
    <table>
        <tr>
            <td style="width: 45%;"><img src="{{ $logo }}" alt="DeveloperJet" width="190" height="54"></td>
            <td class="inv-seller">@foreach ($doc->seller as $line)@if ($loop->first)<strong>{{ $line }}</strong>@else{{ $line }}@endif @unless ($loop->last)<br>@endunless @endforeach</td>
        </tr>
    </table>

    <div class="inv-box">
        <strong>{{ $doc->heading }}</strong><br>
        Invoice Date: {{ $doc->date }}
        @if ($doc->dueDate)<br>Due Date: {{ $doc->dueDate }}@endif
    </div>

    <div class="inv-to">
        <strong>Invoiced To</strong><br>
        @foreach ($doc->client as $line){{ $line }}@unless ($loop->last)<br>@endunless @endforeach
    </div>

    <table class="inv-table">
        <thead><tr><th>Description</th><th class="inv-amount inv-right">Total</th></tr></thead>
        <tbody>
            @foreach ($doc->rows as $row)
                <tr><td>{{ $row['text'] }}</td><td class="inv-right">{{ $row['amount'] }}</td></tr>
            @endforeach
            @foreach ($doc->totals as [$label, $value])
                <tr class="inv-sum"><td class="inv-right">{{ $label }}</td><td class="inv-right">{{ $value }}</td></tr>
            @endforeach
        </tbody>
    </table>

    @if ($doc->transactions)
        <div class="inv-title">Transactions</div>
        <table class="inv-table inv-tx">
            <thead><tr><th style="width: 27%;">Transaction Date</th><th style="width: 21%;">Gateway</th><th>Transaction ID</th><th class="inv-right" style="width: 24%;">Amount</th></tr></thead>
            <tbody>
                @foreach ($doc->transactions as $t)
                    <tr><td>{{ $t['date'] }}</td><td>{{ $t['gateway'] }}</td><td>{{ $t['id'] }}</td><td class="inv-right">{{ $t['amount'] }}</td></tr>
                @endforeach
                <tr class="inv-sum"><td class="inv-right" colspan="3">Balance</td><td class="inv-right">{{ $doc->balance }}</td></tr>
            </tbody>
        </table>
    @endif

    @if ($doc->notes)
        <div class="inv-notes"><strong>Notes</strong><br>{!! nl2br(e($doc->notes)) !!}</div>
    @endif
</div>
