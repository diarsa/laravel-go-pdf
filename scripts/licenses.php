<?php

// Copy upstream notices from downloaded Go modules. Run after go mod download.
$root = dirname(__DIR__);
preg_match_all('/^\s*([a-zA-Z0-9.\/_-]+)\s+v[^\s]+/m', file_get_contents($root.'/engine/go.mod'), $matches);
$p = proc_open(array_merge(['go', 'list', '-m', '-json'], $matches[1]), [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes, $root.'/engine');
$json = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($p) !== 0) {
    throw new RuntimeException('Cannot list Go modules.');
}
preg_match_all('/\{(?:[^{}]|(?R))*\}/s', $json, $objects);
@mkdir($root.'/docs/licenses', 0755, true);
foreach ($objects[0] as $object) {
    $m = json_decode($object, true);
    if (! isset($m['Dir']) || ($m['Main'] ?? false)) {
        continue;
    }
    foreach (['LICENSE*', 'COPYING*', 'NOTICE*', 'AUTHORS*'] as $pattern) {
        foreach (glob($m['Dir'].'/'.$pattern) ?: [] as $file) {
            if (! is_file($file)) {
                continue;
            }
            copy($file, $root.'/docs/licenses/'.str_replace('/', '-', $m['Path']).'-'.basename($file));
        }
    }
    if (str_contains($m['Path'], 'x/image')) {
        foreach (['font/gofont/ttfs/README', 'font/gofont/README'] as $file) {
            if (is_file($m['Dir'].'/'.$file)) {
                copy($m['Dir'].'/'.$file, $root.'/docs/licenses/go-fonts-README');
            }
        }
    }
}
