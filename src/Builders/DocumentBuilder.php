<?php

namespace GoPdf\Builders;

use GoPdf\Exceptions\PdfException;

class DocumentBuilder extends Builder
{
    protected array $operations = [];

    private function append(array $event): static
    {
        $this->mutable();
        $this->operations[] = $event;

        return $this;
    }

    public function text(string $text, float $size = 11): static
    {
        return $this->append(['type' => 'text', 'text' => $text, 'size' => $size]);
    }

    public function heading(string $text, float $size = 20): static
    {
        return $this->append(['type' => 'heading', 'text' => $text, 'size' => $size]);
    }

    public function paragraph(string $text, float $size = 11): static
    {
        return $this->append(['type' => 'paragraph', 'text' => $text, 'size' => $size]);
    }

    public function table(array $columns, iterable $rows, bool $repeat = true): static
    {
        return $this->append(['type' => 'table', 'columns' => array_values($columns), 'rows' => $rows, 'repeat' => $repeat]);
    }

    public function pageBreak(): static
    {
        return $this->append(['type' => 'page_break']);
    }

    public function image(string $source, float $width = 0, float $height = 0): static
    {
        return $this->append(['type' => 'image', 'source' => $source, 'width' => $width, 'height' => $height]);
    }

    public function line(float $x, float $y, float $width, float $height = 0): static
    {
        return $this->append(['type' => 'line', 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height]);
    }

    public function rectangle(float $x, float $y, float $width, float $height): static
    {
        return $this->append(['type' => 'rectangle', 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height]);
    }

    public function watermark(string $text): static
    {
        return $this->append(['type' => 'watermark', 'text' => $text]);
    }

    public function qrCode(string $text, float $size = 100): static
    {
        return $this->append(['type' => 'qr', 'text' => $text, 'width' => $size]);
    }

    protected function events(): iterable
    {
        foreach ($this->operations as $operation) {
            if ($operation['type'] !== 'table') {
                yield $operation;

                continue;
            }
            $rows = $operation['rows'];
            unset($operation['rows']);
            $operation['columns'] = $this->cells($operation['columns']);
            yield $operation;
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new PdfException('Each table row must be an array of scalar cells.');
                }
                yield ['type' => 'row', 'cells' => $this->cells($row)];
            }
        }
        yield ['type' => 'end'];
    }

    protected function cells(array $cells): array
    {
        return array_map(static function (mixed $value): string {
            if (! is_scalar($value) && $value !== null) {
                throw new PdfException('Table cells must be scalar or null.');
            }

            return (string) $value;
        }, array_values($cells));
    }

    protected function chunks(): iterable
    {
        foreach ($this->events() as $event) {
            $json = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
            if (strlen($json) >= $this->config['limits']['line_bytes']) {
                throw new PdfException('Document record exceeds NDJSON line limit.');
            }
            yield $json;
        }
    }
}
