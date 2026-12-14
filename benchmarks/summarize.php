<?php

$input = $argv[1] ?? __DIR__.'/results/local.json';
$data = json_decode(file_get_contents($input), true, flags: JSON_THROW_ON_ERROR);
$groups = [];
foreach ($data['results'] as $row) {
    $groups[$row['pages']][$row['renderer']][] = $row;
}
echo "| Pages | Renderer | Median seconds | p95 seconds | Median peak RSS MiB | PDF bytes |\n|---:|---|---:|---:|---:|---:|\n";
ksort($groups);
foreach ($groups as $pages => $engines) {
    foreach ($engines as $engine => $rows) {
        foreach ($rows as $row) {
            if ($row['status'] !== 'ok') {
                throw new RuntimeException('Failed measurements must be reported, not averaged.');
            }
        }
        $times = array_column($rows, 'seconds');
        sort($times);
        $rss = array_column($rows, 'rss_bytes');
        sort($rss);
        $n = count($rows);
        printf("| %d | %s | %.4f | %.4f | %.2f | %d |\n", $pages, $engine, $times[intdiv($n, 2)], $times[(int) ceil(.95 * $n) - 1], $rss[intdiv($n, 2)] / 1048576, $rows[0]['pdf_bytes']);
    }
}
