<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\OrderException;
use App\Support\InvoiceDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function show(Request $request, Invoice $invoice): View
    {
        abort_unless($request->user()->hasPermission('invoices.view'), 403);

        return view('admin.invoices.show', [
            'invoice' => $invoice->load('items', 'user', 'order'),
            'doc' => InvoiceDocument::make($invoice),
            'canEdit' => $request->user()->hasPermission('invoices.edit') && in_array($invoice->type, ['invoice', 'wallet'], true) && in_array($invoice->status, ['unpaid', 'paid'], true),
            'edits' => AuditLog::with('user')->where('action', 'invoice.edited')->where('subject_type', $invoice->getMorphClass())->where('subject_id', $invoice->id)->latest('id')->limit(20)->get(),
        ]);
    }

    /** Unpaid: texts, amounts, due date, notes. Paid: texts and notes only (the service ignores anything else). */
    public function update(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('invoices.edit'), 403);
        $data = $request->validate([
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'],
            'due_at' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $items = [];
        foreach ($data['items'] ?? [] as $id => $line) {
            $items[(int) $id] = ['description' => $line['description']]
                + (isset($line['amount']) ? ['amount_minor' => (int) round($line['amount'] * 100)] : []);
        }

        try {
            $invoices->edit($invoice, [
                'items' => $items,
                'notes' => $data['notes'] ?? null,
                // Noon in India, so the printed day is the chosen day.
                'due_at' => isset($data['due_at']) ? Carbon::createFromFormat('Y-m-d H:i', $data['due_at'].' 12:00', InvoiceDocument::TIMEZONE)->utc() : null,
            ], $request->user());
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Invoice saved.');
    }

    public function download(Request $request, Invoice $invoice, InvoiceService $invoices): Response
    {
        abort_unless($request->user()->hasPermission('invoices.view'), 403);

        return $invoices->pdf($invoice)->download($invoice->number.'.pdf');
    }
}
