<?php

namespace GoPdf\Tests;

use GoPdf\Exceptions\PdfException;
use GoPdf\Facades\Pdf;
use GoPdf\GoPdfServiceProvider;
use GoPdf\PdfFactory;
use GoPdf\Support\BinaryResolver;
use GoPdf\Support\ProcessLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use Orchestra\Testbench\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PdfTest extends TestCase
{
    private string $temp;

    protected function getPackageProviders($app): array
    {
        return [GoPdfServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = realpath(sys_get_temp_dir()).'/go-pdf-tests-'.bin2hex(random_bytes(8));
        config()->set('go-pdf.temp_path', $this->temp.'/tmp');
        config()->set('go-pdf.lock_path', $this->temp.'/locks');
        $this->app['view']->addLocation(__DIR__.'/fixtures');
    }

    protected function tearDown(): void
    {
        if (isset($this->temp) && is_dir($this->temp)) {
            $this->app['files']->deleteDirectory($this->temp);
        }
        parent::tearDown();
    }

    public function test_native_document_facade_and_file_response(): void
    {
        $response = Pdf::document()->heading('Financial Report')->paragraph('Monthly summary € 125.00')->table(['Description', 'Amount'], [['Service', '125.00']])->pageNumber()->download('report.pdf');
        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', file_get_contents($response->getFile()->getPathname()));
        $path = $response->getFile()->getPathname();
        unset($response);
        gc_collect_cycles();
        self::assertFileDoesNotExist($path);
    }

    public function test_blade_html_and_local_storage(): void
    {
        $path = $this->temp.'/invoice.pdf';
        Pdf::loadView('invoice', ['number' => '0001', 'customer' => 'Ada', 'items' => [['description' => 'Service', 'amount' => '125.00']]])->setPaper('a4', 'landscape')->header('Invoice')->pageNumber()->save($path);
        self::assertStringStartsWith('%PDF-', file_get_contents($path));
        Storage::fake('reports');
        Pdf::loadHtml('<h1>Report</h1><p>Revenue: 125.00</p>')->disk('reports')->save('monthly.pdf');
        Storage::disk('reports')->assertExists('monthly.pdf');
    }

    public function test_lazy_rows_are_consumed_once_and_not_discarded(): void
    {
        $seen = 0;
        $rows = LazyCollection::make(function () use (&$seen) {
            for ($i = 0; $i < 5000; $i++) {
                $seen++;
                yield ['INV-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT), '125.00'];
            }
        });
        $builder = Pdf::table()->title('Invoices')->columns(['Number', 'Amount'])->rows($rows)->repeatTableHeader()->setOptions(['compression' => false]);
        self::assertSame(0, $seen);
        $builder->save($this->temp.'/large.pdf');
        self::assertSame(5000, $seen);
        // Saving again reuses the file; the generator is not replayed.
        $builder->save($this->temp.'/large-copy.pdf');
        self::assertSame(5000, $seen);
        self::assertSame(hash_file('sha256', $this->temp.'/large.pdf'), hash_file('sha256', $this->temp.'/large-copy.pdf'));
    }

    public function test_html_half_page_keeps_one_sheet_per_invoice(): void
    {
        $pdf = Pdf::loadHtml('<style>.invoice+.invoice{break-before:page}</style><div class="invoice">Invoice One</div><div class="invoice">Invoice Two</div>')
            ->setPaper('letter')->fitToHalfPage()->output();
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertStringContainsString('/ToUnicode', $pdf);
        self::assertSame(2, preg_match_all('~/Type\s*/Page\b~', $pdf));
    }

    public function test_factory_isolation_for_long_lived_workers(): void
    {
        $factory = $this->app->make(PdfFactory::class);
        $one = $factory->document()->header('ONLY-FIRST')->paragraph('First')->output();
        $two = $factory->document()->paragraph('Second')->output();
        self::assertNotSame($one, $two);
        self::assertStringNotContainsString('ONLY-FIRST', $two);
        self::assertSame([], glob($this->temp.'/tmp/job-*') ?: []);
    }

    public function test_cancellation_cleans_spool_and_releases_slot(): void
    {
        try {
            Pdf::document()->paragraph('Cancelled')->cancelWhen(fn () => true)->output();
            self::fail('Expected cancellation.');
        } catch (PdfException $e) {
            self::assertStringContainsString('cancelled', $e->getMessage());
        }
        self::assertSame([], glob($this->temp.'/tmp/job-*') ?: []);
        self::assertStringStartsWith('%PDF-', Pdf::document()->text('Next job')->output());
    }

    public function test_invalid_rows_and_remote_assets_fail_closed(): void
    {
        foreach ([fn () => Pdf::table()->columns(['One'])->rows([['one', 'two']])->output(), fn () => Pdf::loadHtml('<img src="http://169.254.169.254/secret">')->output(), fn () => Pdf::loadHtml('<p style="not-a-property:1">Test</p>')->output()] as $run) {
            try {
                $run();
                self::fail('Expected engine rejection.');
            } catch (PdfException $e) {
                self::assertStringContainsString('engine failed', $e->getMessage());
            }
        }
        self::assertSame([], glob($this->temp.'/tmp/job-*') ?: []);
    }

    public function test_process_semaphore_excludes_second_worker(): void
    {
        $limiter = $this->app->make(ProcessLimiter::class);
        $release = $limiter->acquire(config('go-pdf'));
        try {
            $limiter->acquire(config('go-pdf'));
            self::fail('Expected capacity limit.');
        } catch (PdfException $e) {
            self::assertStringContainsString('capacity', $e->getMessage());
        } finally {
            $release();
        }
        $limiter->acquire(config('go-pdf'))();
    }

    public function test_binary_detection_and_integrity(): void
    {
        self::assertSame('linux-arm64', BinaryResolver::platform('Linux', 'aarch64'));
        self::assertSame('darwin-amd64', BinaryResolver::platform('Darwin', 'x86_64'));
        $resolver = $this->app->make(BinaryResolver::class);
        $binary = $resolver->resolve();
        self::assertSame(1, $resolver->metadata($binary)['protocol']);
        mkdir($this->temp, 0700, true);
        copy($binary, $this->temp.'/tampered');
        file_put_contents($this->temp.'/tampered', 'tampered', FILE_APPEND);
        $this->expectException(PdfException::class);
        $resolver->resolve($this->temp.'/tampered');
    }

    public function test_page_and_input_limits_cleanup(): void
    {
        config()->set('go-pdf.limits.pages', 1);
        try {
            Pdf::document()->paragraph('One')->pageBreak()->paragraph('Two')->output();
            self::fail('Expected page limit.');
        } catch (PdfException $e) {
            self::assertStringContainsString('page count limit', $e->getMessage());
        }
        config()->set('go-pdf.limits.input_bytes', 32);
        $this->expectException(PdfException::class);
        Pdf::document()->paragraph(str_repeat('A', 100))->output();
    }

    public function test_diagnostics(): void
    {
        $this->artisan('go-pdf:doctor')->assertSuccessful();
        $this->artisan('go-pdf:version')->assertSuccessful();
        $this->artisan('go-pdf:install')->assertSuccessful();
        $this->artisan('go-pdf:clear-cache')->assertSuccessful();
    }
}
