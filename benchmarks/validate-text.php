<?php

$text = file_get_contents($argv[1]);
$pages = (int) $argv[2];
preg_match_all('/R[0-9]{8}/', $text, $matches);
$counts = array_count_values($matches[0]);
if (count($counts) !== $pages * 30 || max($counts) !== 1) {
    throw new RuntimeException('Missing/duplicate records.');
}
for ($i = 0; $i < $pages * 30; $i++) {
    if (! isset($counts[sprintf('R%08d', $i)])) {
        throw new RuntimeException('Missing record.');
    }
}
foreach (['Record ID', 'Transaction report', 'Confidential'] as $header) {
    if (substr_count($text, $header) !== $pages) {
        throw new RuntimeException('Incorrect repeating header/footer.');
    }
}
echo "Verified $pages pages of complete unique records and repeating headers/footers.\n";
