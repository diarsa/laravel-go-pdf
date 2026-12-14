<?php

namespace GoPdf;

use GoPdf\Builders\DocumentBuilder;
use GoPdf\Builders\HtmlBuilder;
use GoPdf\Builders\TableBuilder;
use GoPdf\Exceptions\PdfException;
use GoPdf\Support\Engine;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\View\Factory as Views;

final class PdfFactory
{
    public function __construct(private readonly Engine $engine, private readonly Filesystems $filesystems, private readonly Views $views, private readonly Repository $config) {}

    public function loadHtml(string $html): HtmlBuilder
    {
        return (new HtmlBuilder($this->engine, $this->filesystems, $this->config->get('go-pdf'), 'html'))->html($html);
    }

    public function loadView(string $view, array $data = []): HtmlBuilder
    {
        return $this->loadHtml($this->views->make($view, $data)->render());
    }

    public function loadFile(string $path): HtmlBuilder
    {
        $canonical = realpath($path);
        $allowed = false;
        foreach ($this->config->get('go-pdf.security.allowed_paths') as $root) {
            $root = realpath($root);
            if ($root && $canonical && str_starts_with($canonical, $root.DIRECTORY_SEPARATOR)) {
                $allowed = true;
            }
        }
        for ($part = $path; $part !== dirname($part); $part = dirname($part)) {
            if (is_link($part)) {
                throw new PdfException('HTML input must not use symbolic links.');
            }
        }
        if (! $canonical || ! is_file($canonical)) {
            throw new PdfException('HTML input file is unavailable, outside allowed paths, or oversized.');
        }
        $size = filesize($canonical);
        if (! $allowed || $size === false || $size > min(8 * 1024 * 1024, $this->config->get('go-pdf.limits.input_bytes'))) {
            throw new PdfException('HTML input file is unavailable, outside allowed paths, or oversized.');
        }
        $html = file_get_contents($canonical);
        if ($html === false) {
            throw new PdfException('Cannot read HTML input file.');
        }

        return $this->loadHtml($html);
    }

    public function document(): DocumentBuilder
    {
        return new DocumentBuilder($this->engine, $this->filesystems, $this->config->get('go-pdf'), 'native');
    }

    public function table(): TableBuilder
    {
        return new TableBuilder($this->engine, $this->filesystems, $this->config->get('go-pdf'), 'table');
    }
}
