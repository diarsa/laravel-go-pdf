<?php

namespace App\Http\Controllers\Report;

use App\Helpers\GlobalHelper;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateReportInvoicePdfJob;
use App\Services\Subscriber\InvoiceSubscriberService;
use App\Services\Subscriber\SubscriberService;
use App\Services\Report\InvoiceReportPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;

class ReportInvoiceController extends Controller
{
    protected $invoiceSubscriberService;
    protected $subscriberService;

    public function __construct(
        InvoiceSubscriberService $invoiceSubscriberService,
        SubscriberService $subscriberService,
    ) {
        $this->invoiceSubscriberService = $invoiceSubscriberService;
        $this->subscriberService = $subscriberService;
    }

    function index()
    {
        return view('report.invoice.index');
    }

    function viewPdfHtml()
    {
        return view('report.invoice.pdf_invoice');
    }

    function viewPdf(Request $request)
    {

        $request->validate([
            'no_connection' => 'required',
            'filter' => 'required',
        ], [
            'no_connection.required' => 'Nomor sambungan tidak boleh kosong.',
            'filter.required' => 'Tipe tidak boleh kosong.',
        ]);

        // trim no_connection
        $trimNoConnection = trim($request->no_connection);
        // split no_connection by spaces
        $noConnections = array_filter(explode(' ', $trimNoConnection));
        
        // ✅ PRESERVE INPUT ORDER: Simpan urutan input asli
        $inputOrder = array_values($noConnections); // Re-index untuk memastikan urutan
        
        // ✅ OPTIMIZED: Batch query untuk check semua no_connection sekaligus
        $existingSubscribers = $this->subscriberService->findByNoConnections($noConnections);
        $validNoConnectionsFromDb = $existingSubscribers->pluck('no_connection')->toArray();
        
        // ✅ IMPORTANT: Sort berdasarkan urutan INPUT, bukan urutan database
        $validNoConnections = [];
        foreach ($inputOrder as $inputNo) {
            if (in_array($inputNo, $validNoConnectionsFromDb)) {
                $validNoConnections[] = $inputNo;
            }
        }
        
        Log::info('📋 Input order preserved', [
            'input_order' => $inputOrder,
            'valid_order' => $validNoConnections,
            'invalid' => array_diff($inputOrder, $validNoConnections),
        ]);
        
        if (empty($validNoConnections)) {
            return response()->json([
                'status' => 'error',
                'message' => "Nomor sambungan tidak ada yang ditemukan.",
            ]);
        }
        
        // ✅ OPTIMIZATION: Use background job for large batches to prevent production timeout
        $useBackgroundJob = count($validNoConnections) > 5;
        
        if ($useBackgroundJob && request()->ajax()) {
            Log::info('🔄 Large batch detected, dispatching to background job', [
                'total_invoices' => count($validNoConnections),
            ]);
            
            // Generate job ID
            $jobId = uniqid('pdf_job_', true);
            
            // Determine template and title based on filter
            $template = '';
            $title = '';
            $subtitle = '';
            
            if ($request->filter == "recapitulation") {
                $title = "REKAPITULASI PIUTANG PELANGGAN";
                $template = 'report.invoice.pdf_invoice_recapitulation';
            } else if ($request->filter == "month") {
                $title = "LAPORAN INVOICE PERBULAN PELANGGAN";
                $template = 'report.invoice.pdf_invoice';
            } else if ($request->filter == "summary") {
                $title = "LAPORAN INVOICE SUMMARY PELANGGAN";
                $template = 'report.invoice.pdf_invoice';
            } else {
                $title = "KWITANSI";
                $template = 'report.invoice.pdf_receipt';
            }
            
            // Dispatch job
            GenerateReportInvoicePdfJob::dispatch(
                $jobId,
                auth()->id(), // ✅ Pass user ID for notification
                $validNoConnections,
                $request->filter,
                $title,
                $subtitle,
                $template,
                rand(111111, 999999)
            );
            
            // Return job ID for polling
            return response()->json([
                'status' => 'info',
                'job_id' => $jobId,
                'message' => 'Mohon ditunggu, PDF sedang digenerate di background. Jika sudah selesai, akan ada notifikasi di pojok kanan atas.',
                'total_invoices' => count($validNoConnections),
                'estimated_time' => count($validNoConnections) * 10 . ' seconds',
            ]);
        }
        
        // filter => recapitulation, month, summary, receipt 
        // set title
        $title = "";
        $subtitle = "";
        $datas = [];
        $randomNumber = rand(111111, 999999);
        $generateMultipleFiles = false; // Flag untuk generate multiple PDF files
        
        if ($request->filter == "recapitulation") {
            $title = "REKAPITULASI PIUTANG PELANGGAN";
            $fileName = 'Laporan-Recapitulasi-Piutang-Pelanggan-'.$randomNumber.'.pdf';
            $template = 'report.invoice.pdf_invoice_recapitulation';
            
            // ✅ OPTIMIZED: Hanya loop valid no_connections
            foreach ($validNoConnections as $noConnection) {
                $data = $this->invoiceSubscriberService->recapitulationOfCustomerReceivables($noConnection);
                $datas[] = $data;
            }
        } else if ($request->filter == "month") {
            $title = "LAPORAN INVOICE PERBULAN PELANGGAN";
            $template = 'report.invoice.pdf_invoice';
            $generateMultipleFiles = true;
            
            // ✅ Generate separate PDF for each no_connection
            foreach ($validNoConnections as $index => $noConnection) {
                $data = $this->invoiceSubscriberService->getCustomerBill($noConnection, $request->filter);
                
                // Generate unique filename for each invoice
                $uniqueFileName = 'Invoice-Perbulan-' . $noConnection . '-' . $randomNumber . '-' . ($index + 1) . '.pdf';
                
                // Generate QR code with unique URL for this specific invoice
                $lastInvoice = $this->invoiceSubscriberService->findLastUnpaidInvoice($noConnection);
                $verifyUrl = route('invoice.verify', ['no_kwitansi' => $lastInvoice?->no_kwitansi]);
                $qrcode = app(InvoiceReportPdf::class)->qrCode($verifyUrl);
                $data['qrcode'] = $qrcode;
                $data['unique_filename'] = $uniqueFileName; // Store filename for later use
                $datas[] = $data;
            }
        } else if ($request->filter == "summary") {
            $title = "LAPORAN INVOICE SUMMARY PELANGGAN";
            $template = 'report.invoice.pdf_invoice';
            $generateMultipleFiles = true;
            
            // ✅ Generate separate PDF for each no_connection
            foreach ($validNoConnections as $index => $noConnection) {
                $data = $this->invoiceSubscriberService->getCustomerBill($noConnection, $request->filter);
                
                // Generate unique filename for each invoice
                $uniqueFileName = 'Invoice-Summary-' . $noConnection . '-' . $randomNumber . '-' . ($index + 1) . '.pdf';
                
                // Generate QR code with unique URL for this specific invoice
                $lastInvoice = $this->invoiceSubscriberService->findLastUnpaidInvoice($noConnection);
                $verifyUrl = route('invoice.verify', ['no_kwitansi' => $lastInvoice?->no_kwitansi]);
                $qrcode = app(InvoiceReportPdf::class)->qrCode($verifyUrl);
                $data['qrcode'] = $qrcode;
                $data['unique_filename'] = $uniqueFileName;
                $datas[] = $data;
            }
        } else {
            $title = "KWITANSI";
            $template = 'report.invoice.pdf_receipt';
            $generateMultipleFiles = true;
            
            // ✅ Generate separate PDF for each no_connection
            foreach ($validNoConnections as $index => $noConnection) {
                $data = $this->invoiceSubscriberService->getReceipt($noConnection);
                
                // Generate unique filename for each receipt
                $uniqueFileName = 'Kwitansi-' . $noConnection . '-' . $randomNumber . '-' . ($index + 1) . '.pdf';
                
                // Generate QR code with unique URL for this specific receipt
                $lastInvoice = $this->invoiceSubscriberService->findLastUnpaidInvoice($noConnection);
                $verifyUrl = route('invoice.verify', ['no_kwitansi' => $lastInvoice?->no_kwitansi]);
                $qrcode = app(InvoiceReportPdf::class)->qrCode($verifyUrl);
                $data['qrcode'] = $qrcode;
                $data['unique_filename'] = $uniqueFileName;
                $datas[] = $data;
            }
        }
        
        if (empty($datas)) {
            return response()->json([
                'status' => 'error',
                'message' => "Nomor sambungan tidak ada ditemukan.",
            ]);
        }

        $kwitansi = null;
        if (!empty($data['subscriberData']) && !empty($data['subscriberData']->invoiceSubscriber)) {
            $invoices = $data['subscriberData']->invoiceSubscriber;
            $firstInvoice = is_iterable($invoices) && method_exists($invoices, 'first') 
                ? $invoices->first() 
                : (is_array($invoices) ? ($invoices[0] ?? null) : null);
                
            $kwitansi = $firstInvoice?->no_kwitansi;
        }

        if ($kwitansi) {
            $subtitle = "Nomor: " . $kwitansi;
        }
        
        if (request()->ajax()) {
            try {
                // ✅ OPTIMIZATION: Increase execution time and memory for large batches
                $invoiceCount = count($datas);
                // 60 seconds per invoice + 120 seconds for combined PDF, min 5 minutes
                $executionTime = max(300, ($invoiceCount * 60) + 120);
                set_time_limit($executionTime);
                
                Log::info('⚙️ Performance settings adjusted', [
                    'invoice_count' => $invoiceCount,
                    'max_execution_time' => $executionTime . 's (' . round($executionTime / 60, 1) . ' minutes)',
                    'memory_limit' => ini_get('memory_limit'),
                ]);
                
                if ($generateMultipleFiles) {
                    // ✅ Generate separate PDF for each invoice
                    $pdfUrls = [];
                    Log::info('🔄 Starting multiple PDF generation', [
                        'total_invoices' => count($datas),
                        'filter' => $request->filter
                    ]);
                    
                    foreach ($datas as $index => $singleData) {
                        $uniqueFileName = $singleData['unique_filename'];
                        $qrCodeUrl = url('api/report/invoice/' . $uniqueFileName);
                        
                        // ✅ Log progress every 5 PDFs to reduce overhead
                        if ($index % 5 === 0 || $index === 0) {
                            Log::info("📄 Progress: {$index}/" . count($datas) . " PDFs generated");
                        }
                        
                        // ✅ Generate PDF dengan HANYA 1 invoice
                        $pdf = app(InvoiceReportPdf::class)->make($template, [
                            'datas' => [$singleData],
                            'title' => $title,
                            'subtitle' => $subtitle
                        ])->setPaper('letter', 'portrait');
                        
                        // ✅ Save PDF ke S3
                        $pdfSize = app(InvoiceReportPdf::class)->store($pdf, 'report/' . $uniqueFileName);
                        
                        $pdfUrls[] = [
                            'index' => $index + 1,
                            'filename' => $uniqueFileName,
                            'url' => $qrCodeUrl,
                            'no_connection' => $singleData['subscriberData']->no_connection ?? 'N/A',
                            'qr_code_url' => $qrCodeUrl,
                            'size_kb' => round($pdfSize / 1024, 2),
                        ];
                        
                        // ✅ Free memory immediately after each PDF
                        unset($pdf);
                        gc_collect_cycles();
                    }
                    
                    Log::info('✅ All PDFs generated successfully', [
                        'total_files' => count($pdfUrls)
                    ]);
                    
                    // ✅ If only 1 invoice, preview directly like before
                    if (count($pdfUrls) === 1) {
                        Log::info('📄 Single invoice detected, returning direct PDF preview');
                        $singlePdf = $pdfUrls[0];
                        
                        // Generate signed URL for the PDF (valid for 60 minutes)
                        $signedUrl = Storage::disk('s3')->temporaryUrl(
                            'report/' . $singlePdf['filename'], 
                            now()->addMinutes(60)
                        );
                        
                        // Create iframe HTML like snappyPdfIframe() does
                        $iframe = <<<HTML
                            <div class="row justify-content-center">
                                <iframe src="{$signedUrl}" width="100%" height="700px">
                                    This browser does not support PDFs. Please download the PDF to view it:
                                    <a href="{$signedUrl}">Download PDF</a>
                                </iframe>
                            </div>
                        HTML;
                        
                        // Return in the same format as snappyPdfIframe()
                        return response()->json([
                            'status' => 'success',
                            'message' => 'Data berhasil ditampilkan.',
                            'iframe' => $iframe,
                        ]);
                    }
                    
                    // ✅ Generate combined PDF for preview (all invoices)
                    $combinedFileName = 'Combined-' . $request->filter . '-' . $randomNumber . '.pdf';
                    
                    Log::info('📄 Generating combined PDF for preview', [
                        'total_invoices' => count($datas),
                    ]);
                    
                    $combinedPdf = app(InvoiceReportPdf::class)->make($template, [
                        'datas' => $datas,
                        'title' => $title,
                        'subtitle' => $subtitle
                    ])->setPaper('letter', 'portrait');
                    
                    $combinedPdfSize = app(InvoiceReportPdf::class)->store($combinedPdf, 'report/' . $combinedFileName);
                    
                    Log::info('✅ Combined PDF generated successfully', [
                        'filename' => $combinedFileName,
                        'size_kb' => round($combinedPdfSize / 1024, 2),
                    ]);
                    
                    // Generate signed URL for combined PDF preview
                    $combinedSignedUrl = Storage::disk('s3')->temporaryUrl(
                        'report/' . $combinedFileName, 
                        now()->addMinutes(60)
                    );
                    
                    // Create iframe for combined PDF preview
                    $iframe = <<<HTML
                        <div class="row justify-content-center">
                            <iframe src="{$combinedSignedUrl}" width="100%" height="700px">
                                This browser does not support PDFs. Please download the PDF to view it:
                                <a href="{$combinedSignedUrl}">Download PDF</a>
                            </iframe>
                        </div>
                    HTML;
                    
                    return response()->json([
                        'status' => 'success',
                        'message' => 'Data berhasil ditampilkan. Total ' . count($pdfUrls) . ' invoice dengan QR code unik.',
                        'iframe' => $iframe, // Combined PDF for preview
                        'individual_files' => $pdfUrls, // Individual PDFs with unique QR codes
                        'total_files' => count($pdfUrls),
                        'combined_file' => [
                            'filename' => $combinedFileName,
                            'url' => url('api/report/invoice/' . $combinedFileName),
                            'size_kb' => round($combinedPdfSize / 1024, 2),
                        ],
                        'note' => 'Preview menampilkan semua invoice. Untuk QR code unik, download individual files.',
                    ]);
                } else {
                    // ✅ Single PDF for recapitulation
                    $fileName = $fileName ?? 'Laporan-' . $randomNumber . '.pdf';
                    $pdf = app(InvoiceReportPdf::class)->make($template, compact('datas', 'title', 'subtitle'))->setPaper('letter', 'portrait');
                    return app(InvoiceReportPdf::class)->iframe($pdf, 'report/' . $fileName);
                }
            } catch (\Throwable $th) {
                Log::error('❌ Error generating PDF', [
                    'error' => $th->getMessage(),
                    'trace' => $th->getTraceAsString()
                ]);
                return response()->json([
                    'status' => 'error',
                    'message' => $th->getMessage(),
                ]);
            }
        }

        return view($template, compact('datas', 'title', 'subtitle'));
    }

    function toHtml(Request $request)
    {
        return $this->viewPdf($request);
    }

    /**
     * Get invoice PDF by filename
     *
     * @param string $filename
     *
     * @return Response|JsonResponse PDF
     */
    public function getReportInvoicePDFbyName(string $filename) : Response|JsonResponse
    {
        try {
            $pdfContent = Storage::disk('s3')->get('report/' . $filename);
            if (!$pdfContent) {
                return $this->responseError('Sorry, the requested invoice file was not found.');
            }

            // Set header respons untuk konten PDF
            $response = new Response($pdfContent, 200);
            $response->header('Content-Type', 'application/pdf');
            $response->header('Content-Disposition', 'inline; filename="' . $filename . '"');

            return $response;
        } catch (\Throwable $th) {
            return $this->responseError($th->getMessage());
        }
    }

    /**
     * Check PDF generation job status
     *
     * @param string $jobId
     * @return JsonResponse
     */
    public function checkJobStatus(string $jobId): JsonResponse
    {
        $status = \Illuminate\Support\Facades\Cache::get("pdf_job_{$jobId}");
        
        if (!$status) {
            return response()->json([
                'status' => 'not_found',
                'message' => 'Job not found or expired',
            ], 404);
        }
        
        return response()->json($status);
    }
}
