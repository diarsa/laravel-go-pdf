<?php

namespace GoPdf\Support;

use GoPdf\Exceptions\PdfException;

final class JobDirectory
{
    public readonly string $path;

    public function __construct(string $root)
    {
        self::ensureDirectory($root);
        $this->path = $root.'/job-'.bin2hex(random_bytes(16));
        if (! mkdir($this->path, 0700)) {
            throw new PdfException('Cannot create private PDF job directory.');
        }
    }

    public static function ensureDirectory(string $path): void
    {
        // The application owns the parent directories. Refuse symlink components.
        for ($p = $path; $p !== dirname($p); $p = dirname($p)) {
            if (is_link($p)) {
                throw new PdfException('PDF directories must not contain symbolic links.');
            }
        }
        if (! is_dir($path) && ! @mkdir($path, 0700, true) && ! is_dir($path)) {
            throw new PdfException('Cannot create PDF directory.');
        }
        if (! is_writable($path)) {
            throw new PdfException('PDF directory is not writable.');
        }
    }

    public function cleanup(): void
    {
        foreach (['input', 'config.json', 'output.pdf'] as $file) {
            if (is_file($this->path.'/'.$file) || is_link($this->path.'/'.$file)) {
                @unlink($this->path.'/'.$file);
            }
        }
        foreach (glob($this->path.'/.go-pdf-*.part') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->path);
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}
