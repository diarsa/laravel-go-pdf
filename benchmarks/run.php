<?php

// Development-only harness. Each renderer starts in a fresh process.
$root = dirname(__DIR__);
$runs = (int) ($argv[1] ?? 5);
$counts = isset($argv[2]) ? array_map('intval', explode(',', $argv[2])) : [1, 10, 100, 500, 1000, 5000];
$engines = isset($argv[3]) ? explode(',', $argv[3]) : ['native', 'fpdf', 'gopdf'];
$platform = PHP_OS_FAMILY === 'Darwin' ? 'darwin' : 'linux';
$arch = in_array(php_uname('m'), ['arm64', 'aarch64']) ? 'arm64' : 'amd64';
$results = [];
$run = static function (array $args, string $out, int $timeout = 120): array {
    $start = hrtime(true);
    $process = proc_open($args, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $out.'.stdout', 'w'], 2 => ['file', $out.'.stderr', 'w']], $pipes);
    do {
        usleep(10000);
        $status = proc_get_status($process);
        if ((hrtime(true) - $start) / 1e9 > $timeout) {
            proc_terminate($process, 9);
            proc_close($process);

            return ['status' => 'timeout', 'seconds' => (hrtime(true) - $start) / 1e9];
        }
    } while ($status['running']);
    proc_close($process);
    $measurement = is_file($out.'.usage.json') ? json_decode(file_get_contents($out.'.usage.json'), true) : ['status' => 'measurement-failed'];

    return $measurement + ['pdf_bytes' => is_file($out) ? filesize($out) : null];
};
foreach ($counts as $pages) {
    $dir = $root.'/build/benchmark-'.$pages;
    $p = proc_open([PHP_BINARY, __DIR__.'/generate.php', (string) $pages, $dir], [STDIN, STDOUT, STDERR], $pipes);
    if (proc_close($p) !== 0) {
        throw new RuntimeException('Fixture generation failed');
    }
    foreach ($engines as $engine) {
        for ($i = 0; $i < $runs; $i++) {
            $output = $dir.'/'.$engine.'.pdf';
            @unlink($output);
            $command = match ($engine) {
                'native' => [$root.'/binaries/go-pdf-native-'.$platform.'-'.$arch, '--config', $dir.'/config.json', '--input', $dir.'/input.ndjson', '--output', $output],
                'fpdf','gopdf' => [$root.'/build/candidates', '--engine', $engine, '--pages', (string) $pages, '--output', $output],
                'dompdf' => [PHP_BINARY, '-d', 'memory_limit=512M', __DIR__.'/dompdf/render.php', (string) $pages, $output],
                default => throw new RuntimeException('Unknown renderer'),
            };
            @unlink($output.'.usage.json');
            $command = array_merge([$root.'/build/measure', $output.'.usage.json'], $command);
            $measurement = $run($command, $output);
            if (is_file($output.'.php.json')) {
                $measurement += json_decode(file_get_contents($output.'.php.json'), true);
            }
            $measurement += ['renderer' => $engine, 'pages' => $pages, 'run' => $i + 1, 'input_spool_bytes' => filesize($dir.'/input.ndjson'), 'correctness' => 'pending-independent-validation'];
            $results[] = $measurement;
            echo json_encode($measurement, JSON_UNESCAPED_SLASHES)."\n";
        }
    }
}
$meta = ['date' => date(DATE_ATOM), 'os' => php_uname(), 'php' => PHP_VERSION, 'runs' => $runs, 'constraints' => 'unconstrained host; not a 512 MB/1 vCPU container', 'engine_manifest' => json_decode(file_get_contents($root.'/binaries/manifest.json'), true), 'go_mod' => file_get_contents($root.'/engine/go.mod'), 'results' => $results];
file_put_contents($argv[4] ?? __DIR__.'/results/local.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
