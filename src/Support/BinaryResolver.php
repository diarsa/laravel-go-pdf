<?php

namespace GoPdf\Support;

use GoPdf\Exceptions\PdfException;
use Symfony\Component\Process\Process;

final class BinaryResolver
{
    public const VERSION = '0.1.0-alpha.1';

    public const PROTOCOL = 1;

    public function __construct(private readonly string $directory) {}

    public static function platform(?string $os = null, ?string $arch = null): string
    {
        $os ??= PHP_OS_FAMILY;
        $arch ??= php_uname('m');
        $system = match (strtolower($os)) {
            'linux' => 'linux', 'darwin' => 'darwin', 'windows' => 'windows',
            default => throw new PdfException('Unsupported operating system: '.$os),
        };
        $cpu = match (strtolower($arch)) {
            'x86_64', 'amd64' => 'amd64', 'aarch64', 'arm64' => 'arm64',
            default => throw new PdfException('Unsupported CPU architecture: '.$arch),
        };

        return $system.'-'.$cpu;
    }

    public function resolve(?string $override = null, string $mode = 'native'): string
    {
        $manifest = json_decode((string) @file_get_contents($this->directory.'/manifest.json'), true);
        if (! is_array($manifest) || ($manifest['version'] ?? null) !== self::VERSION || ($manifest['protocol'] ?? null) !== self::PROTOCOL) {
            throw new PdfException('Missing or incompatible binary manifest. Use an official packaged distribution or run scripts/build-binaries.php in a development checkout.');
        }
        $platform = self::platform();
        $entry = $manifest['binaries'][$platform] ?? null;
        if (! is_array($entry)) {
            throw new PdfException('No bundled engine for '.$platform.'. Install a supported package build or provide a matching verified GO_PDF_BINARY.');
        }
        $fullChecksum = $entry['sha256'];
        if ($mode !== 'html' && isset($entry['native'])) {
            $entry = $entry['native'];
        }
        $file = $override ?: $this->directory.'/'.$entry['file'];
        if (is_link($file) || ! is_file($file)) {
            throw new PdfException('Native PDF engine is missing or is a symbolic link.');
        }
        $checksum = (string) hash_file('sha256', $file);
        if (! hash_equals($entry['sha256'], $checksum) && ! ($override && hash_equals($fullChecksum, $checksum))) {
            throw new PdfException('Native PDF engine checksum mismatch. Reinstall the package from a trusted distribution.');
        }
        if (PHP_OS_FAMILY !== 'Windows' && ! is_executable($file)) {
            // Composer archives can lose executable bits. Only chmod verified bytes.
            if (! @chmod($file, 0755)) {
                throw new PdfException('Verified engine is not executable. Set executable permissions during deployment.');
            }
            clearstatcache(true, $file);
        }

        return $file;
    }

    /** @return array{version: string, protocol: int, modes: list<string>} */
    public function metadata(string $file): array
    {
        $process = new Process([$file, '--version'], timeout: 5);
        $process->run();
        $data = json_decode($process->getOutput(), true);
        if (! $process->isSuccessful() || ! is_array($data) || ($data['protocol'] ?? null) !== self::PROTOCOL || ($data['version'] ?? null) !== self::VERSION) {
            throw new PdfException('Native PDF engine version/protocol mismatch.');
        }

        return $data;
    }
}
