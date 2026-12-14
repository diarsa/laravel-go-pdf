<?php

// Deterministic equivalent fixed-layout table fixture, 30 data rows per page.
$pages = filter_var($argv[1] ?? 1, FILTER_VALIDATE_INT);
$directory = $argv[2] ?? dirname(__DIR__).'/build';
if ($pages < 1 || $pages > 5000) {
    throw new InvalidArgumentException('pages must be 1..5000');
}
@mkdir($directory, 0700, true);
$stream = fopen($directory.'/input.ndjson', 'wb');
for ($page = 0; $page < $pages; $page++) {
    if ($page) {
        fwrite($stream, "{\"type\":\"page_break\"}\n");
    }
    fwrite($stream, json_encode(['type' => 'table', 'columns' => ['Record ID', 'Description', 'Amount'], 'repeat' => false])."\n");
    for ($row = 0; $row < 30; $row++) {
        $id = sprintf('R%08d', $page * 30 + $row);
        fwrite($stream, json_encode(['type' => 'row', 'cells' => [$id, 'Service payment', '125.00']])."\n");
    }
}
fwrite($stream, "{\"type\":\"end\"}\n");
fclose($stream);
$limits = ['input_bytes' => 536870912, 'output_bytes' => 536870912, 'pages' => 5000, 'line_bytes' => 1048576, 'asset_bytes' => 8388608, 'image_pixels' => 16000000];
file_put_contents($directory.'/config.json', json_encode(['protocol' => 1, 'mode' => 'table', 'paper' => 'a4', 'header' => 'Transaction report', 'footer' => 'Confidential', 'page_number' => true, 'compression' => true, 'limits' => $limits]));
