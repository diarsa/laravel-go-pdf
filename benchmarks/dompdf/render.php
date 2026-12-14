<?php

use Dompdf\Options;

require __DIR__.'/vendor/autoload.php';
require dirname(__DIR__).'/html-fixture.php';
$root = dirname(__DIR__, 2);
$pages = (int) $argv[1];
$output = $argv[2];
@mkdir($root.'/build/dompdf-fonts', 0700, true);
$options = new Options;
$options->set('isRemoteEnabled', false);
$options->set('chroot', $root.'/build');
$options->set('fontDir', $root.'/build/dompdf-fonts');
$options->set('fontCache', $root.'/build/dompdf-fonts');
$dompdf = new Dompdf\Dompdf($options);
$dompdf->setPaper('a4');
$html = '';
foreach (benchmarkHtml($pages, 'file://'.$root.'/build/fonts/Go-Regular.ttf') as $chunk) {
    $html .= $chunk;
}
$dompdf->loadHtml($html);
$dompdf->render();
$font = $dompdf->getFontMetrics()->getFont('BenchmarkGo');
$dompdf->getCanvas()->page_text(40, 20, 'Transaction report', $font, 10);
$dompdf->getCanvas()->page_text(40, 821, 'Confidential | Page {PAGE_NUM}', $font, 9);
file_put_contents($output, $dompdf->output());
file_put_contents($output.'.php.json', json_encode(['php_peak_bytes' => memory_get_peak_usage(true)]));
