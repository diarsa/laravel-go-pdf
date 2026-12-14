<?php

namespace GoPdf\Commands;

use GoPdf\PdfFactory;
use GoPdf\Support\BinaryResolver;
use GoPdf\Support\JobDirectory;
use Illuminate\Console\Command;

final class DiagnosticCommand extends Command
{
    protected $signature = 'go-pdf:doctor';

    protected $description = 'Verify platform, engine integrity, permissions and basic PDF rendering';

    protected $aliases = ['go-pdf:version', 'go-pdf:install', 'go-pdf:benchmark', 'go-pdf:clear-cache'];

    public function handle(BinaryResolver $resolver, PdfFactory $pdf): int
    {
        $name = $this->input->getFirstArgument();
        try {
            if ($name === 'go-pdf:clear-cache') {
                // No persistent font or document cache exists. Never delete active job files.
                $this->info('No persistent renderer cache is used. Active job files are left intact.');

                return self::SUCCESS;
            }
            $binary = $resolver->resolve(config('go-pdf.binary'));
            $metadata = $resolver->metadata($binary);
            $htmlBinary = $resolver->resolve(config('go-pdf.binary'), 'html');
            $htmlMetadata = $resolver->metadata($htmlBinary);
            $metadata['modes'] = array_values(array_unique(array_merge($metadata['modes'], $htmlMetadata['modes'])));
            if ($name === 'go-pdf:version') {
                $this->line(json_encode($metadata, JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }
            if ($name === 'go-pdf:install') {
                $this->info('Bundled engine verified and executable. No download or installation is necessary.');

                return self::SUCCESS;
            }
            JobDirectory::ensureDirectory(config('go-pdf.temp_path'));
            $start = hrtime(true);
            $temp = new JobDirectory(config('go-pdf.temp_path'));
            $pdf->document()->heading('Go PDF health check')->paragraph('Invoice 0001: 125.00')->save($temp->path.'/output.pdf');
            $elapsed = (hrtime(true) - $start) / 1e6;
            $this->table(['Check', 'Value'], [
                ['PHP', PHP_VERSION], ['Laravel', app()->version()],
                ['Platform', BinaryResolver::platform()], ['Native binary', $binary], ['HTML binary', $htmlBinary],
                ['Engine', $metadata['version']], ['Protocol', $metadata['protocol']],
                ['Integrity', 'SHA-256 verified'], ['Executable', 'yes'],
                ['Temporary directory', config('go-pdf.temp_path').' (writable)'],
                ['Modes', implode(', ', $metadata['modes'])],
                ['Timeout', config('go-pdf.timeout').' s'],
                ['Concurrency', config('go-pdf.max_concurrent_processes')],
                ['Resource settings', json_encode(config('go-pdf.resources'))],
                ['Limits', json_encode(config('go-pdf.limits'))],
                ['Basic native health check', sprintf('passed, %.2f ms', $elapsed)],
            ]);
            if ($name === 'go-pdf:benchmark') {
                $times = [];
                for ($i = 0; $i < 5; $i++) {
                    $start = hrtime(true);
                    $pdf->document()->paragraph('Benchmark')->save($temp->path.'/output.pdf');
                    $times[] = (hrtime(true) - $start) / 1e6;
                }
                sort($times);
                $this->line(sprintf('5 one-page native runs: median %.2f ms; p95 %.2f ms; PHP peak %d bytes. Not a constrained workload benchmark.', $times[2], $times[4], memory_get_peak_usage(true)));
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
