<?php

namespace App\Services\Report;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use GoPdf\Builders\HtmlBuilder;
use GoPdf\Facades\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

/** Go PDF adapter for Laporan > Invoice, including queued batch generation. */
final class InvoiceReportPdf
{
    public function make(string $template, array $data): HtmlBuilder
    {
        $html = view($template, [...$data, 'goPdf' => true])->render();
        $head = stripos($html, '</head>');
        if ($head === false) {
            throw new \RuntimeException('Invoice template must contain an HTML head.');
        }
        $html = substr_replace($html, '<style>'.$this->fontStyles().'</style>', $head, 0);

        return Pdf::loadHtml($html)
            ->setPaper('letter', 'portrait')
            ->fitToHalfPage()
            ->setMargins(28.35); // Existing wkhtmltopdf default: 10 mm.
    }

    /** Embed the application's real Courier New files, never a lookalike. */
    private function fontStyles(): string
    {
        $directory = config('report-pdf.courier_new_path', PHP_OS_FAMILY === 'Darwin'
            ? '/System/Library/Fonts/Supplemental' : public_path('fonts/courier-new'));
        $faces = [
            ['Courier New.ttf', 400, 'normal'],
            ['Courier New Bold.ttf', 700, 'normal'],
            ['Courier New Italic.ttf', 400, 'italic'],
            ['Courier New Bold Italic.ttf', 700, 'italic'],
        ];
        $css = '';
        foreach ($faces as [$name, $weight, $style]) {
            $path = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$name;
            if (! is_file($path) || ! is_readable($path) || is_link($path) || filesize($path) > 2 * 1024 * 1024) {
                throw new \RuntimeException('Courier New font files are unavailable. Configure report-pdf.courier_new_path with all four TrueType faces.');
            }
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new \RuntimeException('Cannot read invoice font.');
            }
            $css .= "@font-face{font-family:'Courier New';font-weight:$weight;font-style:$style;src:url('data:font/ttf;base64,".base64_encode($bytes)."')}";
        }

        // A fixed footer at the original full-page bottom would force needless
        // shrinking of otherwise short receipts/recaps. Keep it with the content.
        return $css."body{font-family:'Courier New'}footer{position:static}";
    }

    /** Embed PNG bytes; no HTTP, S3, Imagick or GD is needed to make the QR. */
    public function qrCode(string $url): string
    {
        if (strlen($url) > 2048) {
            throw new \InvalidArgumentException('Invoice verification URL exceeds QR input limit.');
        }
        $matrix = Encoder::encode($url, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $scale = 8;
        $quiet = 4;
        $modules = $matrix->getWidth();
        $size = ($modules + $quiet * 2) * $scale;
        $raw = '';
        for ($y = -$quiet; $y < $modules + $quiet; $y++) {
            $row = '';
            for ($x = -$quiet; $x < $modules + $quiet; $x++) {
                $black = $x >= 0 && $y >= 0 && $x < $modules && $y < $modules && $matrix->get($x, $y) === 1;
                $row .= str_repeat($black ? "\x00" : "\xff", $scale);
            }
            // PNG grayscale scanline, filter 0, repeated at an integer module scale.
            $raw .= str_repeat("\x00".$row, $scale);
        }
        $compressed = gzcompress($raw, 6);
        if ($compressed === false) {
            throw new \RuntimeException('Invoice QR compression failed.');
        }
        $png = "\x89PNG\r\n\x1a\n"
            .$this->pngChunk('IHDR', pack('NNCCCCC', $size, $size, 8, 0, 0, 0, 0))
            .$this->pngChunk('IDAT', $compressed)
            .$this->pngChunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }

    /** Upload the completed PDF through a file stream rather than output(). */
    public function store(HtmlBuilder $pdf, string $path): int
    {
        $pdf->disk('s3')->save($path);

        return Storage::disk('s3')->size($path);
    }

    public function iframe(HtmlBuilder $pdf, string $path): JsonResponse
    {
        $this->store($pdf, $path);
        $url = e(Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(60)));

        return response()->json([
            'status' => 'success',
            'message' => 'Data berhasil ditampilkan.',
            'iframe' => '<div class="row justify-content-center"><iframe src="'.$url.'" width="100%" height="700px">'
                .'This browser does not support PDFs. <a href="'.$url.'">Download PDF</a></iframe></div>',
        ]);
    }
}
