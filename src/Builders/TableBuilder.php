<?php

namespace GoPdf\Builders;

use GoPdf\Exceptions\PdfException;

final class TableBuilder extends DocumentBuilder
{
    private string $title = '';

    private array $columnNames = [];

    private iterable $rowSource = [];

    private bool $repeatHeader = true;

    public function title(string $title): static
    {
        $this->mutable();
        $this->title = $title;

        return $this;
    }

    public function columns(array $columns): static
    {
        $this->mutable();
        $this->columnNames = $columns;

        return $this;
    }

    public function rows(iterable $rows): static
    {
        $this->mutable();
        $this->rowSource = $rows;

        return $this;
    }

    public function repeatTableHeader(bool $repeat = true): static
    {
        $this->mutable();
        $this->repeatHeader = $repeat;

        return $this;
    }

    protected function events(): iterable
    {
        if ($this->title !== '') {
            yield ['type' => 'heading', 'text' => $this->title];
        }
        yield ['type' => 'table', 'columns' => $this->cells($this->columnNames), 'repeat' => $this->repeatHeader];
        foreach ($this->rowSource as $row) {
            if (! is_array($row)) {
                throw new PdfException('Each table row must be an array.');
            }
            yield ['type' => 'row', 'cells' => $this->cells($row)];
        }
        yield from parent::events();
    }
}
