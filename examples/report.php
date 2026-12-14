<?php

use App\Models\Invoice;
use GoPdf\Facades\Pdf;

// In a Laravel controller, with a real application model:
return Pdf::table()
    ->title('Invoice Report')
    ->columns(['Invoice Number', 'Customer Name', 'Amount', 'Status'])
    ->rows(Invoice::query()->lazyById(1000)->map(fn ($invoice) => [
        $invoice->number, $invoice->customer_name,
        (string) $invoice->amount, $invoice->status,
    ]))
    ->repeatTableHeader()
    ->setPaper('a4', 'landscape')
    ->pageNumber()
    ->download('invoices.pdf');
