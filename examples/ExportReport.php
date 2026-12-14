<?php

namespace App\Jobs;

use App\Models\Invoice;
use GoPdf\Facades\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ExportReport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public int $tries = 3;

    public function __construct(public readonly int $accountId) {}

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(): void
    {
        Pdf::table()->columns(['Number', 'Amount'])
            ->rows(Invoice::query()->where('account_id', $this->accountId)->lazyById(1000)->map(fn ($invoice) => [$invoice->number, (string) $invoice->amount]))
            ->pageNumber()->disk('s3')->save('reports/account-'.$this->accountId.'.pdf');
    }
}
