<?php

namespace GoPdf\Builders;

final class HtmlBuilder extends Builder
{
    private string $html = '';

    /** Keep each logical HTML page in the top half of its own paper sheet. */
    public function fitToHalfPage(): static
    {
        $this->mutable();
        $this->options['fit_half_page'] = true;

        return $this;
    }

    public function html(string $html): static
    {
        $this->mutable();
        $this->html = $html;

        return $this;
    }

    protected function chunks(): iterable
    {
        for ($offset = 0, $length = strlen($this->html); $offset < $length; $offset += 65536) {
            yield substr($this->html, $offset, 65536);
        }
    }
}
