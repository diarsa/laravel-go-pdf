<?php

// Reproducible local/release build; never executed by Composer or a PDF request.
$root = dirname(__DIR__);
if (! is_dir($root.'/binaries') && ! mkdir($root.'/binaries', 0755, true)) {
    throw new RuntimeException('Cannot create binaries directory.');
}
$platforms = array_slice($argv, 1) ?: ['linux-amd64', 'linux-arm64', 'darwin-amd64', 'darwin-arm64', 'windows-amd64'];
$manifest = ['version' => '0.1.0-alpha.1', 'protocol' => 1, 'binaries' => []];
foreach ($platforms as $platform) {
    if (! preg_match('/^(linux|darwin|windows)-(amd64|arm64)$/', $platform, $match)) {
        throw new RuntimeException('Invalid platform.');
    }
    $env = array_merge(getenv(), ['CGO_ENABLED' => '0', 'GOOS' => $match[1], 'GOARCH' => $match[2]]);
    foreach (['full', 'native'] as $variant) {
        $filename = 'go-pdf-'.($variant === 'native' ? 'native-' : '').$platform.($match[1] === 'windows' ? '.exe' : '');
        $command = ['go', 'build', '-mod=mod', '-trimpath', '-buildvcs=false', '-ldflags=-s -w -buildid='];
        if ($variant === 'native') {
            $command[] = '-tags=native_only';
        }
        array_push($command, '-o', $root.'/binaries/'.$filename, './cmd/go-pdf');
        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $root.'/engine', $env);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Binary compilation failed: '.$platform);
        }
        chmod($root.'/binaries/'.$filename, 0755);
        $entry = ['file' => $filename, 'sha256' => hash_file('sha256', $root.'/binaries/'.$filename)];
        if ($variant === 'native') {
            $manifest['binaries'][$platform]['native'] = $entry;
        } else {
            $manifest['binaries'][$platform] = $entry;
        }
    }
}
file_put_contents($root.'/binaries/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo 'Built and checksummed '.(count($platforms) * 2)." engine binaries.\n";
