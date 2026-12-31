@extends('layouts.admin')

@section('title', $invoice->typeLabel().' '.$invoice->number)
@section('heading', $invoice->typeLabel().' '.$invoice->number)

@push('head')
    @include('invoices._styles')
    @include('invoices._screen')
@endpush

@section('content')
    @php $unpaid = $invoice->isUnpaid(); @endphp
    <div class="admin-actions-row" style="margin-bottom:14px">
        <a class="admin-btn admin-btn-quiet" href="{{ route('admin.resource.index', 'invoices') }}">All invoices</a>
        <a class="admin-btn admin-btn-quiet" href="{{ route('admin.invoices.download', $invoice) }}">Download PDF</a>
        @if ($invoice->order && auth()->user()->hasPermission('orders.view'))<a class="admin-btn admin-btn-quiet" href="{{ route('admin.orders.show', $invoice->order) }}">Open order {{ $invoice->order->number }}</a>@endif
    </div>

    <div class="inv-sheet" style="margin-bottom:18px">@include('invoices._paper', ['logo' => asset('images/logo-invoice.png')])</div>

    @if ($canEdit)
        <section class="admin-card">
            <h2>Edit</h2>
            <p class="muted small">{{ $unpaid
                ? 'Not paid yet: you can change the text, amounts, due date and notes. GST and the total are worked out again, and the client pays the new total. Renewals keep the agreed price.'
                : 'Paid: only the text and the notes can be changed. Amounts, dates and the invoice type stay as they are.' }}</p>
            <form method="POST" action="{{ route('admin.invoices.update', $invoice) }}" class="admin-form" data-loading-form>
                @csrf @method('PUT')
                @foreach ($invoice->items as $item)
                    <div class="admin-form-grid">
                        <label>Description<input name="items[{{ $item->id }}][description]" required maxlength="255" value="{{ old("items.{$item->id}.description", $item->description) }}"></label>
                        @if ($unpaid)
                            <label>Amount before GST (₹)<input type="number" name="items[{{ $item->id }}][amount]" min="0" step="0.01" required value="{{ old("items.{$item->id}.amount", number_format($item->netMinor() / 100, 2, '.', '')) }}"></label>
                        @endif
                    </div>
                @endforeach
                <div class="admin-form-grid">
                    @if ($unpaid)<label>Due date<input type="date" name="due_at" value="{{ old('due_at', $invoice->due_at?->copy()->setTimezone(\App\Support\InvoiceDocument::TIMEZONE)->format('Y-m-d')) }}"></label>@endif
                    <label class="span-2">Notes<textarea name="notes" rows="3" maxlength="1000">{{ old('notes', $invoice->notes) }}</textarea></label>
                </div>
                @if ($invoice->tax_type === 'gst')<p class="muted small">Notes are never printed on a GST invoice.</p>@endif
                <div class="admin-form-actions"><button class="admin-btn" type="submit">Save invoice</button></div>
            </form>
        </section>
    @endif

    @if ($edits->isNotEmpty())
        <section class="admin-card"><h2>Changes</h2>
            <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>When</th><th>By</th><th>What</th><th>Before</th><th>After</th></tr></thead>
                <tbody>@foreach ($edits as $edit)@foreach ($edit->meta['changes'] ?? [] as $what => $change)
                    <tr><td data-label="When">{{ $edit->created_at->format('d M Y H:i') }}</td><td data-label="By">{{ $edit->user?->name ?? '—' }}</td><td data-label="What">{{ $what }}</td>
                        <td data-label="Before">{{ str_ends_with($what, 'amount') ? \App\Support\Money::inr((int) $change['old']) : ($change['old'] ?? '—') }}</td>
                        <td data-label="After">{{ str_ends_with($what, 'amount') ? \App\Support\Money::inr((int) $change['new']) : ($change['new'] ?? '—') }}</td></tr>
                @endforeach @endforeach</tbody></table></div>
        </section>
    @endif
@endsection
