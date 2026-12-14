<?php

namespace App\Jobs;

use App\Helpers\GlobalHelper;
use App\Services\Subscriber\InvoiceSubscriberService;
use App\Services\Report\InvoiceReportPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GenerateReportInvoicePdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 1800; // 30 minutes
    public $tries = 1;

    protected $jobId;
    protected $userId;
    protected $validNoConnections;
    protected $filter;
    protected $title;
    protected $subtitle;
    protected $template;
    protected $randomNumber;

    /**
     * Create a new job instance.
     */
    public function __construct(
        string $jobId,
        ?int $userId,
        array $validNoConnections,
        string $filter,
        string $title,
        string $subtitle,
        string $template,
        int $randomNumber
    ) {
        $this->jobId = $jobId;
        $this->userId = $userId;
        $this->validNoConnections = $validNoConnections;
        $this->filter = $filter;
        $this->title = $title;
        $this->subtitle = $subtitle;
        $this->template = $template;
        $this->randomNumber = $randomNumber;
    }

    /**
     * Execute the job.
     */
    public function handle(InvoiceSubscriberService $invoiceSubscriberService): void
    {
        try {
            Log::info('🚀 Starting PDF generation job', [
                'job_id' => $this->jobId,
                'total_invoices' => count($this->validNoConnections),
                'filter' => $this->filter,
            ]);

            // Update status to processing
            $this->updateStatus('processing', 0);

            $datas = [];
            $pdfUrls = [];

            // Step 1: Fetch data for all invoices
            foreach ($this->validNoConnections as $index => $noConnection) {
                $data = $this->fetchInvoiceData($invoiceSubscriberService, $noConnection);
                
                if ($data) {
                    // Use no_kwitansi from the latest paid invoice if available (receipt filter)
                    $noKwitansi = $data['subscriberData']->invoiceSubscriber
                        ?->last()?->no_kwitansi ?? null;

                    $uniqueFileName = $noKwitansi
                        ? GlobalHelper::getInvoiceFileName($noKwitansi)
                        : $this->generateFileName($noConnection, $index);

                    $verifyUrl = $noKwitansi
                        ? route('invoice.verify', ['no_kwitansi' => $noKwitansi])
                        : url('api/report/invoice/' . $uniqueFileName);

                    $qrcode = app(InvoiceReportPdf::class)->qrCode($verifyUrl);

                    $data['qrcode'] = $qrcode;
                    $data['unique_filename'] = $uniqueFileName;
                    $datas[] = $data;
                }

                // Update progress
                $progress = round((($index + 1) / count($this->validNoConnections)) * 30); // 0-30%
                $this->updateStatus('processing', $progress, 'Fetching invoice data...');
            }

            if (empty($datas)) {
                $this->updateStatus('failed', 0, 'No invoice data found');
                return;
            }

            // Step 2: Generate individual PDFs
            foreach ($datas as $index => $singleData) {
                $uniqueFileName = $singleData['unique_filename'];
                $qrCodeUrl = url('api/report/invoice/' . $uniqueFileName);

                if ($index % 5 === 0 || $index === 0) {
                    Log::info("📄 Progress: {$index}/" . count($datas) . " PDFs generated");
                }

                // Generate PDF
                $pdf = app(InvoiceReportPdf::class)->make($this->template, [
                    'datas' => [$singleData],
                    'title' => $this->title,
                    'subtitle' => $this->subtitle
                ])->setPaper('letter', 'portrait');

                $pdfSize = app(InvoiceReportPdf::class)->store($pdf, 'report/' . $uniqueFileName);

                $pdfUrls[] = [
                    'index' => $index + 1,
                    'filename' => $uniqueFileName,
                    'url' => $qrCodeUrl,
                    'no_connection' => $singleData['subscriberData']->no_connection ?? 'N/A',
                    'qr_code_url' => $qrCodeUrl,
                    'size_kb' => round($pdfSize / 1024, 2),
                ];

                // Free memory
                unset($pdf);
                gc_collect_cycles();

                // Update progress (30-80%)
                $progress = 30 + round((($index + 1) / count($datas)) * 50);
                $this->updateStatus('processing', $progress, 'Generating PDF ' . ($index + 1) . '/' . count($datas) . '...');
            }

            Log::info('✅ All individual PDFs generated', ['total' => count($pdfUrls)]);

            // Step 3: Generate combined PDF
            $this->updateStatus('processing', 80, 'Generating combined PDF...');

            $combinedFileName = 'Combined-' . $this->filter . '-' . $this->randomNumber . '.pdf';
            
            $combinedPdf = app(InvoiceReportPdf::class)->make($this->template, [
                'datas' => $datas,
                'title' => $this->title,
                'subtitle' => $this->subtitle
            ])->setPaper('letter', 'portrait');

            $combinedPdfSize = app(InvoiceReportPdf::class)->store($combinedPdf, 'report/' . $combinedFileName);

            Log::info('✅ Combined PDF generated', [
                'filename' => $combinedFileName,
                'size_kb' => round($combinedPdfSize / 1024, 2),
            ]);

            // Generate signed URL
            $combinedSignedUrl = Storage::disk('s3')->temporaryUrl(
                'report/' . $combinedFileName,
                now()->addMinutes(60)
            );

            // Create iframe
            $iframe = <<<HTML
                <div class="row justify-content-center">
                    <iframe src="{$combinedSignedUrl}" width="100%" height="700px">
                        This browser does not support PDFs. Please download the PDF to view it:
                        <a href="{$combinedSignedUrl}">Download PDF</a>
                    </iframe>
                </div>
            HTML;

            // Calculate estimated pages (each invoice typically 1-2 pages)
            $estimatedPages = count($pdfUrls) * 2; // Conservative estimate
            $combinedSizeKb = round($combinedPdfSize / 1024, 2);
            $combinedSizeMb = round($combinedSizeKb / 1024, 2);
            
            // Final result
            $result = [
                'status' => 'success',
                'message' => 'Data berhasil ditampilkan. Total ' . count($pdfUrls) . ' invoice dengan QR code unik. ' .
                             'Combined PDF: ~' . $estimatedPages . ' halaman (' . $combinedSizeMb . ' MB).',
                'iframe' => $iframe,
                'individual_files' => $pdfUrls,
                'total_files' => count($pdfUrls),
                'combined_file' => [
                    'filename' => $combinedFileName,
                    'url' => url('api/report/invoice/' . $combinedFileName),
                    'size_kb' => $combinedSizeKb,
                    'size_mb' => $combinedSizeMb,
                    'estimated_pages' => $estimatedPages,
                ],
                'note' => 'Preview menampilkan semua invoice. Untuk QR code unik, download individual files.',
            ];

            // Update status to completed
            $this->updateStatus('completed', 100, 'All PDFs generated successfully', $result);

            // ✅ Send notification to user
            if (!empty($this->userId)) {
                $combinedPath = 'report/' . $combinedFileName;
                
                // Generate absolute HTTPS URL for proxy
                $link = route('api.proxy.file', ['path' => $combinedPath], true);
                if (str_starts_with($link, 'http://')) {
                    $link = preg_replace('/^http:\/\//i', 'https://', $link);
                }
                
                sendNotification(
                    $this->userId,
                    'Invoice PDF Berhasil Digenerate',
                    'Total ' . count($pdfUrls) . ' invoice (~' . $estimatedPages . ' halaman, ' . $combinedSizeMb . ' MB) telah berhasil digenerate. Klik untuk mengunduh.',
                    $link,
                    'Invoice PDF Berhasil Digenerate (PDF)'
                );
                
                Log::info('✅ Notification sent to user', [
                    'user_id' => $this->userId,
                    'total_files' => count($pdfUrls),
                ]);
            }

            Log::info('✅ PDF generation job completed', ['job_id' => $this->jobId]);

        } catch (\Throwable $th) {
            Log::error('❌ PDF generation job failed', [
                'job_id' => $this->jobId,
                'error' => $th->getMessage(),
                'trace' => $th->getTraceAsString(),
            ]);

            $this->updateStatus('failed', 0, $th->getMessage());
            
            // ✅ Send failure notification
            if (!empty($this->userId)) {
                sendNotification(
                    $this->userId,
                    'Invoice PDF Gagal Digenerate',
                    'Terjadi kesalahan: ' . $th->getMessage(),
                    '',
                    'Invoice PDF Gagal Digenerate'
                );
            }
        }
    }

    /**
     * Fetch invoice data based on filter type
     */
    private function fetchInvoiceData(InvoiceSubscriberService $service, string $noConnection)
    {
        if ($this->filter == 'recapitulation') {
            return $service->recapitulationOfCustomerReceivables($noConnection);
        } elseif ($this->filter == 'month' || $this->filter == 'summary') {
            return $service->getCustomerBill($noConnection, $this->filter);
        } else { // receipt
            return $service->getReceipt($noConnection);
        }
    }

    /**
     * Generate unique filename for PDF
     */
    private function generateFileName(string $noConnection, int $index): string
    {
        $prefix = match($this->filter) {
            'month' => 'Invoice-Perbulan',
            'summary' => 'Invoice-Summary',
            'receipt' => 'Kwitansi',
            default => 'Invoice',
        };

        return "{$prefix}-{$noConnection}-{$this->randomNumber}-" . ($index + 1) . ".pdf";
    }

    /**
     * Update job status in cache
     */
    private function updateStatus(string $status, int $progress, string $message = '', array $result = []): void
    {
        $data = [
            'status' => $status,
            'progress' => $progress,
            'message' => $message,
            'updated_at' => now()->toIso8601String(),
        ];

        if (!empty($result)) {
            $data['result'] = $result;
        }

        Cache::put("pdf_job_{$this->jobId}", $data, now()->addHours(2));
    }
}
