<?php

$root=dirname(__DIR__,2);
$original=$root.'/.cache/integration/sipapi/original';
$targets=[
 'app/Http/Controllers/Report/ReportInvoiceController.php',
 'app/Jobs/GenerateReportInvoicePdfJob.php',
 'app/Services/Report/InvoiceReportPdf.php',
 'resources/views/report/invoice/pdf_invoice.blade.php',
 'resources/views/report/template/header.blade.php',
];
$patch='';
foreach($targets as$path){
 $before=is_file($original.'/'.$path)?$original.'/'.$path:'/dev/null';
 $p=proc_open(['diff','-u','--label',$before==='/dev/null'?'/dev/null':'a/'.$path,'--label','b/'.$path,$before,__DIR__.'/'.$path],[STDIN,1=>['pipe','w'],STDERR],$pipes);
 $diff=stream_get_contents($pipes[1]);fclose($pipes[1]);$code=proc_close($p);
 if($code>1)throw new RuntimeException('Cannot prepare patch');
 $patch.=$diff;
}
file_put_contents(__DIR__.'/invoice-go-pdf.patch',$patch);
echo "Created reviewable SIPAPI integration patch.\n";
