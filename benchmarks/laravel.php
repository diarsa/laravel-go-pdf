<?php

use GoPdf\GoPdfServiceProvider;
use GoPdf\PdfFactory;
use Illuminate\Contracts\Console\Kernel;
use Orchestra\Testbench\Foundation\Application;

// Full package path, Generator -> bounded spool -> native CLI -> local save.
require dirname(__DIR__).'/vendor/autoload.php';
$app = Application::create();
$app->make(Kernel::class)->bootstrap();
$app->register(GoPdfServiceProvider::class);
$root = dirname(__DIR__);
$app['config']->set('go-pdf.temp_path', $root.'/build/laravel-tmp');
$app['config']->set('go-pdf.lock_path', $root.'/build/laravel-locks');
$pages = (int) ($argv[1] ?? 1000);
$rows = (static function () use ($pages) {
    for ($i = 0; $i < $pages * 33; $i++) {
        yield [sprintf('R%08d', $i), 'Service payment', '125.00'];
    }
})();
$start = hrtime(true);
$app->make(PdfFactory::class)->table()->columns(['Record ID', 'Description', 'Amount'])->rows($rows)->pageNumber()->save($root.'/build/laravel-report.pdf');
echo json_encode(['seconds' => (hrtime(true) - $start) / 1e9, 'php_peak_bytes' => memory_get_peak_usage(true), 'records' => $pages * 33, 'pdf_bytes' => filesize($root.'/build/laravel-report.pdf')])."\n";
