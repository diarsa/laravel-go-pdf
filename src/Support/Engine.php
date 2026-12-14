<?php

namespace GoPdf\Support;

use GoPdf\Exceptions\PdfException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class Engine
{
    public function __construct(private readonly BinaryResolver $binaries, private readonly ProcessLimiter $limiter) {}

    /** Incrementally spools records to disk before spawning one short-lived process. */
    public function render(array $config, array $options, iterable $chunks, ?callable $cancelled = null): JobDirectory
    {
        $binary = $this->binaries->resolve($config['binary'], $options['mode']);
        $job = new JobDirectory($config['temp_path']);
        $release = $this->limiter->acquire($config);
        $process = null;
        $input = null;
        $started = microtime(true);
        $timeout = (float) $config['timeout'];
        if ($timeout <= 0) {
            $release();
            throw new PdfException('PDF timeout must be positive.');
        }
        try {
            $input = fopen($job->path.'/input', 'x+b');
            if ($input === false) {
                throw new PdfException('Cannot create input spool.');
            }
            chmod($job->path.'/input', 0600);
            $bytes = 0;
            foreach ($chunks as $chunk) {
                if (($cancelled && $cancelled()) || connection_aborted()) {
                    throw new PdfException('PDF generation cancelled.');
                }
                if (microtime(true) - $started >= $timeout) {
                    throw new PdfException('PDF input generation timed out.');
                }
                $bytes += strlen($chunk);
                if ($bytes > $config['limits']['input_bytes'] || $bytes > $config['limits']['temp_bytes'] - 65536) {
                    throw new PdfException('PDF input or temporary disk budget exceeded.');
                }
                if (fwrite($input, $chunk) !== strlen($chunk)) {
                    throw new PdfException('Cannot write input spool.');
                }
            }
            fflush($input);
            rewind($input);
            $options['limits']['output_bytes'] = min($options['limits']['output_bytes'], $config['limits']['temp_bytes'] - $bytes - 65536);
            if (file_put_contents($job->path.'/config.json', json_encode($options, JSON_THROW_ON_ERROR)) === false) {
                throw new PdfException('Cannot write engine configuration.');
            }
            chmod($job->path.'/config.json', 0600);
            $remaining = max(0.001, $timeout - (microtime(true) - $started));
            $env = [];
            foreach (['go_memory_limit' => 'GOMEMLIMIT', 'go_gc' => 'GOGC', 'max_procs' => 'GOMAXPROCS'] as $key => $name) {
                if ($config['resources'][$key] !== null) {
                    $env[$name] = (string) $config['resources'][$key];
                }
            }
            $process = new Process([$binary, '--config', $job->path.'/config.json', '--output', $job->path.'/output.pdf', '--timeout', $remaining.'s'], env: $env, input: $input, timeout: $remaining + 2);
            $stdout = '';
            $stderr = '';
            $process->start(function (string $type, string $data) use (&$stdout, &$stderr, &$process): void {
                if ($type === Process::OUT) {
                    $stdout .= $data;
                } else {
                    $stderr .= $data;
                }
                $process->clearOutput();
                $process->clearErrorOutput();
                if (strlen($stdout) + strlen($stderr) > 8192) {
                    throw new PdfException('Engine diagnostic output limit exceeded.');
                }
            });
            while ($process->isRunning()) {
                $process->checkTimeout();
                if (($cancelled && $cancelled()) || connection_aborted()) {
                    throw new PdfException('PDF generation cancelled.');
                }
                usleep(10000);
            }
            $process->wait();
            if (! $process->isSuccessful()) {
                $error = json_decode($stderr, true);
                throw new PdfException('PDF engine failed: '.($error['error']['message'] ?? 'no valid diagnostic; check process resource limits.'));
            }
            $result = json_decode($stdout, true);
            if (($result['protocol'] ?? null) !== BinaryResolver::PROTOCOL || ! is_file($job->path.'/output.pdf')) {
                throw new PdfException('Invalid engine response.');
            }
            $handle = fopen($job->path.'/output.pdf', 'rb');
            $signature = $handle ? fread($handle, 5) : '';
            if ($handle) {
                fclose($handle);
            }
            if ($signature !== '%PDF-') {
                throw new PdfException('Invalid engine output.');
            }

            return $job;
        } catch (ProcessTimedOutException $e) {
            throw new PdfException('PDF generation timed out.', previous: $e);
        } finally {
            if ($process?->isRunning()) {
                $process->stop(0.5);
            }
            if (is_resource($input)) {
                fclose($input);
            }
            $release();
        }
    }
}
