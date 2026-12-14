<?php

namespace GoPdf\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PdfResponse extends BinaryFileResponse
{
    public function __construct(private readonly JobDirectory $job)
    {
        parent::__construct($job->path.'/output.pdf', 200, ['Content-Type' => 'application/pdf'], false);
        $this->deleteFileAfterSend(true);
    }

    public function sendContent(): static
    {
        try {
            return parent::sendContent();
        } finally {
            $this->job->cleanup();
        }
    }
}
