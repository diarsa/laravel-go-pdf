<?php

$root = dirname(__DIR__);
$m = json_decode(file_get_contents($root.'/binaries/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($m['binaries'] as $platform => $entry) {
    foreach ([$entry, $entry['native']] as $binary) {
        $file = $root.'/binaries/'.$binary['file'];
        if (! is_file($file) || ! hash_equals($binary['sha256'], hash_file('sha256', $file))) {
            throw new RuntimeException('Binary checksum mismatch: '.$platform);
        }
    }
}
echo 'Verified '.(count($m['binaries']) * 2)." binary checksums.\n";
