<?php

// Read the application checkout; write a reviewable patch only in this package.
$application = $argv[1] ?? '/Users/diarsa/baliprov/sipapi-backend';
$patch = '';
foreach ([
    'app/Helpers/GlobalHelper.php',
    'app/Services/Report/InvoiceReportPdf.php',
    'resources/views/report/invoice/pdf_invoice.blade.php',
    'resources/views/report/invoice/pdf_receipt.blade.php',
    'config/report-pdf.php',
] as $file) {
    $before = is_file($application.'/'.$file) ? $application.'/'.$file : '/dev/null';
    $process = proc_open(['diff', '-u', '--label', $before === '/dev/null' ? '/dev/null' : 'a/'.$file,
        '--label', 'b/'.$file, $before, __DIR__.'/'.$file], [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    $patch .= stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) > 1) {
        throw new RuntimeException('Cannot compare application files.');
    }
}
file_put_contents(__DIR__.'/invoice-half-page-fonts.patch', $patch);
echo "Prepared invoice-half-page-fonts.patch; application checkout was not modified.\n";
