<?php

// Runs against synthetic invoice data; never boots SIPAPI or accesses its DB/S3.
require dirname(__DIR__,2).'/vendor/autoload.php';
$source=$argv[1]??'/Users/diarsa/baliprov/sipapi-backend';
require $source.'/vendor/autoload.php';
require_once __DIR__.'/app/Services/Report/InvoiceReportPdf.php';
if (!class_exists(App\Helpers\GlobalHelper::class)) require $source.'/app/Helpers/GlobalHelper.php';
$app=Orchestra\Testbench\Foundation\Application::create();
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->register(GoPdf\GoPdfServiceProvider::class);
$app->register(SimpleSoftwareIO\QrCode\QrCodeServiceProvider::class);
$root=dirname(__DIR__,2);$output=$root.'/build/'.(getenv('GO_PDF_SMOKE_OUTPUT') ?: 'sipapi-smoke');
GoPdf\Support\JobDirectory::ensureDirectory($output.'/views');
$app->usePublicPath($source.'/public');
$app['config']->set('view.compiled',$output.'/views');
$app['config']->set('go-pdf.temp_path',$output.'/tmp');
$app['config']->set('go-pdf.lock_path',$output.'/locks');
$app['config']->set('go-pdf.security.allowed_paths',[$source.'/public']);
$app['view']->getFinder()->setPaths([__DIR__.'/resources/views',$source.'/resources/views']);
$app['view']->addNamespace('go-pdf-smoke', __DIR__.'/fixtures');
$renderer=$app->make(App\Services\Report\InvoiceReportPdf::class);
$qr = $renderer->qrCode('https://example.test/verify/TEST-0001');
file_put_contents($output.'/qr.png', base64_decode(explode(',', $qr, 2)[1]));
$category=(object)['category_code'=>'RTB','category_name'=>'Rumah Tangga B'];
$invoice=(object)['subscriber_name'=>'Pelanggan Uji','no_connection'=>'TEST-0001','month'=>1,'year'=>2026,'bill'=>20000,'user'=>(object)['name'=>'Petugas Uji']];
$subscriber=(object)['owner_name'=>'Pelanggan Uji','no_connection'=>'TEST-0001','building_address'=>'Alamat data sintetis','owner_phone_number'=>'0000000000','categoryDetail'=>$category,'invoiceSubscriber'=>collect([$invoice])];
if (getenv('GO_PDF_SMOKE_LONG_FIELDS')) {
    $subscriber->owner_name = str_repeat('Nama Pelanggan Sintetis Panjang ', 4);
    $subscriber->building_address = str_repeat('Jalan Alamat Sintetis Kelurahan Kecamatan Kabupaten ', 5);
}
$summary=['subscriberData'=>$subscriber,'monthsNotPaid'=>['Januari 2026'],'listPrice'=>[20000],'type'=>'summary','totalMonths'=>2,'totalReceivables'=>40000,'qrcode'=>$renderer->qrCode('https://example.test/verify/TEST-0001')];
$monthly=[...$summary,'type'=>'month','monthsNotPaid'=>['January 2026','February 2026'],'listPrice'=>[20000,20000]];
$receipt=[...$summary,'totalBill'=>20000];
$recap=[...$summary,'date'=>'2026-01-01','price'=>20000,'lastPaymentDate'=>'2025-12-25','totalMonthsPayment'=>1,'monthsThatAlreadyPaid'=>'Desember 2025'];
$cases=[
 'summary'=>['report.invoice.pdf_invoice',[$summary]],
 'month'=>['report.invoice.pdf_invoice',[$monthly]],
 'combined'=>['report.invoice.pdf_invoice',[$summary,[...$summary,'subscriberData'=>(object)[...get_object_vars($subscriber),'owner_name'=>'Pelanggan Kedua','no_connection'=>'TEST-0002']]]],
 'receipt'=>['report.invoice.pdf_receipt',[$receipt]],
 'recapitulation'=>['report.invoice.pdf_invoice_recapitulation',[$recap]],
];
if ($pages = (int) getenv('GO_PDF_SMOKE_PAGES')) {
    if ($pages < 1 || $pages > 100) throw new InvalidArgumentException('Smoke pages must be 1..100.');
    $monthly['monthsNotPaid'] = array_map(fn($i) => 'Bulan Uji '.$i, range(1, $pages));
    $monthly['listPrice'] = array_fill(0, $pages, 20000);
    $cases = ['month' => ['report.invoice.pdf_invoice', [$monthly]]];
}
foreach($cases as$name=>[$template,$datas]){
 $file=$output.'/'.$name.'.pdf';
 $renderer->make($template,['datas'=>$datas,'title'=>'UJI INVOICE '.strtoupper($name),'subtitle'=>'Data sintetis'])->save($file);
 echo $name.': '.filesize($file)." bytes\n";
}
// Storage::fake exercises the real package stream upload, without any S3 call.
Illuminate\Support\Facades\Storage::fake('s3');
Illuminate\Support\Facades\Storage::disk('s3')->buildTemporaryUrlsUsing(fn($path,$expires,$options)=>'https://example.test/fake/'.basename($path));
$pdf=$renderer->make('report.invoice.pdf_invoice',['datas'=>[$summary],'title'=>'UJI UPLOAD','subtitle'=>'Data sintetis']);
$response=$renderer->iframe($pdf,'report/test-invoice.pdf');
if($response->getData(true)['status']!=='success')throw new RuntimeException('Invalid iframe response');
if(!Illuminate\Support\Facades\Storage::disk('s3')->exists('report/test-invoice.pdf'))throw new RuntimeException('Stream upload missing');
echo "Fake storage stream + iframe passed; no database or external upload used.\n";
$renderer->make('go-pdf-smoke::font-proof', [])->save($output.'/font-proof.pdf');
echo "Courier New regular, bold, italic, bold italic proof generated.\n";
$fontPath = $app['config']->get('report-pdf.courier_new_path', PHP_OS_FAMILY === 'Darwin'
    ? '/System/Library/Fonts/Supplemental' : public_path('fonts/courier-new'));
$app['config']->set('report-pdf.courier_new_path', $output.'/missing-fonts');
try {
    $renderer->make('go-pdf-smoke::font-proof', []);
    throw new RuntimeException('Missing Courier New files were silently replaced.');
} catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(), 'Courier New font files are unavailable')) throw $e;
} finally {
    $app['config']->set('report-pdf.courier_new_path', $fontPath);
}
echo "Missing required Courier New fails explicitly.\n";
