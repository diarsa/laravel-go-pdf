<?php

namespace GoPdf\Builders;

use GoPdf\Exceptions\PdfException;
use GoPdf\Support\BinaryResolver;
use GoPdf\Support\Engine;
use GoPdf\Support\JobDirectory;
use GoPdf\Support\PdfResponse;
use Illuminate\Contracts\Filesystem\Factory;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

abstract class Builder
{
    protected array $options;

    private ?string $storageDisk = null;

    private ?JobDirectory $result = null;

    private $cancellation = null;

    public function __construct(protected readonly Engine $engine, protected readonly Factory $filesystems, protected readonly array $config, string $mode)
    {
        $limits = $config['limits'];
        unset($limits['temp_bytes']);
        $this->options = [
            'protocol' => BinaryResolver::PROTOCOL,
            'mode' => $mode,
            'paper' => $config['default_paper'],
            'orientation' => $config['default_orientation'],
            'margins' => [40, 40, 40, 40],
            'header' => '', 'footer' => '', 'page_number' => false,
            'compression' => (bool) $config['compression'],
            'allowed_paths' => $config['security']['allowed_paths'],
            'limits' => $limits,
            'base_url' => 'file://'.str_replace(DIRECTORY_SEPARATOR, '/', public_path()).'/',
        ];
    }

    protected function mutable(): void
    {
        if ($this->result !== null) {
            throw new PdfException('A rendered builder is immutable. Create a new builder for another document.');
        }
    }

    public function setPaper(string|array $paper, string $orientation = 'portrait'): static
    {
        $this->mutable();
        if (is_array($paper)) {
            if (count($paper) !== 2 || ! is_numeric($paper[0]) || ! is_numeric($paper[1])) {
                throw new PdfException('Custom paper must be [width, height] in points.');
            }
            [$this->options['width'], $this->options['height']] = array_map('floatval', $paper);
            $paper = 'custom';
        }
        $this->options['paper'] = strtolower($paper);
        $this->options['orientation'] = strtolower($orientation);

        return $this;
    }

    /** Points, in CSS order: top, right, bottom, left. */
    public function setMargins(float|array $margins): static
    {
        $this->mutable();
        $this->options['margins'] = is_array($margins) ? array_values($margins) : array_fill(0, 4, $margins);

        return $this;
    }

    /** Rendering options only. Security/process budgets come from application config. */
    public function setOptions(array $options): static
    {
        $this->mutable();
        foreach ($options as $key => $value) {
            if (! in_array($key, ['compression', 'font'], true)) {
                throw new PdfException('Unsupported rendering option: '.$key);
            }
            $this->options[$key] = $value;
        }

        return $this;
    }

    public function header(string $text): static
    {
        $this->mutable();
        $this->options['header'] = $text;

        return $this;
    }

    public function footer(string $text): static
    {
        $this->mutable();
        $this->options['footer'] = $text;

        return $this;
    }

    public function pageNumber(bool $enabled = true): static
    {
        $this->mutable();
        $this->options['page_number'] = $enabled;

        return $this;
    }

    public function cancelWhen(callable $callback): static
    {
        $this->mutable();
        $this->cancellation = $callback;

        return $this;
    }

    public function disk(string $disk): static
    {
        $this->storageDisk = $disk;

        return $this;
    }

    abstract protected function chunks(): iterable;

    private function render(): JobDirectory
    {
        return $this->result ??= $this->engine->render($this->config, $this->options, $this->chunks(), $this->cancellation);
    }

    public function output(): string
    {
        $data = file_get_contents($this->render()->path.'/output.pdf');
        if ($data === false) {
            throw new PdfException('Cannot read rendered PDF.');
        }

        return $data;
    }

    public function save(string $path): static
    {
        $source = $this->render()->path.'/output.pdf';
        if ($this->storageDisk !== null) {
            $handle = fopen($source, 'rb');
            if ($handle === false) {
                throw new PdfException('Cannot open PDF for upload.');
            }
            try {
                if (! $this->filesystems->disk($this->storageDisk)->put($path, $handle)) {
                    throw new PdfException('Storage rejected PDF upload.');
                }
            } finally {
                fclose($handle);
            }
        } else {
            JobDirectory::ensureDirectory(dirname($path));
            if (is_link($path)) {
                throw new PdfException('Output destination must not be a symlink.');
            }
            $temp = tempnam(dirname($path), '.go-pdf-save-');
            if ($temp === false) {
                throw new PdfException('Cannot create output file.');
            }
            try {
                if (! copy($source, $temp) || ! chmod($temp, 0600) || ! rename($temp, $path)) {
                    throw new PdfException('Cannot atomically save PDF.');
                }
            } finally {
                if (is_file($temp)) {
                    unlink($temp);
                }
            }
        }

        return $this;
    }

    public function download(string $filename = 'document.pdf'): PdfResponse
    {
        return $this->response($filename, ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    public function inline(string $filename = 'document.pdf'): PdfResponse
    {
        return $this->response($filename, ResponseHeaderBag::DISPOSITION_INLINE);
    }

    public function stream(string $filename = 'document.pdf'): PdfResponse
    {
        return $this->inline($filename);
    }

    private function response(string $filename, string $disposition): PdfResponse
    {
        if ($filename === '' || preg_match('/[\r\n\\\\\/\x00]/', $filename)) {
            throw new PdfException('PDF filename must be a basename.');
        }
        $response = new PdfResponse($this->render());
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'document.pdf';
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition($disposition, $filename, $fallback));

        return $response;
    }
}
