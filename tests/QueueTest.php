<?php

namespace GoPdf\Tests;

use GoPdf\Facades\Pdf;
use GoPdf\GoPdfServiceProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Queue;
use Orchestra\Testbench\TestCase;

final class ReportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $path, public string $text) {}

    public function handle(): void
    {
        Pdf::document()->paragraph($this->text)->save($this->path);
    }
}

final class QueueTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GoPdfServiceProvider::class];
    }

    public function test_serialized_sync_queue_jobs_generate_independent_reports(): void
    {
        $root = realpath(sys_get_temp_dir()).'/go-pdf-queue-'.bin2hex(random_bytes(8));
        config()->set('go-pdf.temp_path', $root.'/tmp');
        config()->set('go-pdf.lock_path', $root.'/locks');
        config()->set('queue.default', 'sync');
        try {
            Queue::push(unserialize(serialize(new ReportJob($root.'/first.pdf', 'First queued report'))));
            Queue::push(unserialize(serialize(new ReportJob($root.'/second.pdf', 'Second queued report'))));
            self::assertFileExists($root.'/first.pdf');
            self::assertNotSame(hash_file('sha256', $root.'/first.pdf'), hash_file('sha256', $root.'/second.pdf'));
            self::assertSame([], glob($root.'/tmp/job-*') ?: []);
        } finally {
            $this->app['files']->deleteDirectory($root);
        }
    }
}
