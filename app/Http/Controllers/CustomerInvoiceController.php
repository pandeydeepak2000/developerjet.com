<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\InvoiceDocument;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CustomerInvoiceController extends Controller
{
    /** The invoice as a web page: same content and look as the PDF. */
    public function show(Invoice $invoice): View
    {
        $this->authorize('view', $invoice);
        abort_unless($invoice->number, 404);

        return view('invoices.show', ['invoice' => $invoice, 'doc' => InvoiceDocument::make($invoice)]);
    }

    public function download(Invoice $invoice, InvoiceService $invoices): Response
    {
        $this->authorize('view', $invoice);
        abort_unless($invoice->number, 404);

        return $invoices->pdf($invoice)->download($invoice->number.'.pdf');
    }
}
