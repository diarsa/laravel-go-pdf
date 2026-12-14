<?php

namespace GoPdf\Support;

use Closure;
use GoPdf\Exceptions\PdfException;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\LockProvider;

final class ProcessLimiter
{
    public function __construct(private readonly Factory $cache) {}

    public function acquire(array $config): Closure
    {
        $max = (int) $config['max_concurrent_processes'];
        if ($max < 1 || $max > 128) {
            throw new PdfException('max_concurrent_processes must be between 1 and 128.');
        }
        if ($config['lock_store']) {
            $store = $this->cache->store($config['lock_store']);
            $provider = $store->getStore();
            if (! $provider instanceof LockProvider) {
                throw new PdfException('Configured cache store does not support atomic locks.');
            }
            for ($slot = 0; $slot < $max; $slot++) {
                $lock = $provider->lock($config['lock_namespace'].':'.$slot, (int) ceil($config['timeout']) + 30);
                if ($lock->get()) {
                    return static fn () => $lock->release();
                }
            }
        } else {
            JobDirectory::ensureDirectory($config['lock_path']);
            for ($slot = 0; $slot < $max; $slot++) {
                $path = $config['lock_path'].'/slot-'.$slot.'.lock';
                if (is_link($path)) {
                    throw new PdfException('Semaphore file must not be a symlink.');
                }
                $file = fopen($path, 'c');
                if ($file === false) {
                    throw new PdfException('Cannot open process semaphore.');
                }
                if (flock($file, LOCK_EX | LOCK_NB)) {
                    return static function () use ($file): void {
                        flock($file, LOCK_UN);
                        fclose($file);
                    };
                }
                fclose($file);
            }
        }
        throw new PdfException('PDF process capacity exhausted; retry the job with backoff.');
    }
}
