<?php

// Independent parser validation of the final output per renderer/page count.
$root = dirname(__DIR__);
$file = $argv[1] ?? __DIR__.'/results/local.json';
$data = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$groups = [];
foreach ($data['results'] as $row) {
    $groups[$row['renderer'].':'.$row['pages']] = $row;
}
$checked = [];
foreach ($groups as $row) {
    $pdf = $root.'/build/benchmark-'.$row['pages'].'/'.$row['renderer'].'.pdf';
    $p = proc_open([$root.'/build/validate-pdf', $pdf, (string) $row['pages']], [STDIN, STDOUT, STDERR], $pipes);
    if (proc_close($p) !== 0) {
        throw new RuntimeException('Independent PDF validation failed; do not compare these results.');
    }
    $checked[] = ['renderer' => $row['renderer'], 'pages' => $row['pages'], 'records' => $row['pages'] * 30, 'pdf_sha256' => hash_file('sha256', $pdf)];
}
$data['validation'] = ['method' => 'macOS PDFKit independent page/text parser', 'scope' => 'final file per renderer and page count, not every repeated run', 'checks' => 'all sequential record IDs exactly once; 30 records/page; repeating column header/title/footer', 'checked' => $checked];
file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
