<?php

namespace GoPdf;

use GoPdf\Commands\DiagnosticCommand;
use GoPdf\Support\BinaryResolver;
use Illuminate\Support\ServiceProvider;

final class GoPdfServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/go-pdf.php', 'go-pdf');
        $this->app->bind(BinaryResolver::class, fn () => new BinaryResolver(__DIR__.'/../binaries'));
        // Every factory call creates an independent builder; no document state in a singleton.
        $this->app->bind(PdfFactory::class);
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/go-pdf.php' => config_path('go-pdf.php')], 'go-pdf-config');
        if ($this->app->runningInConsole()) {
            $this->commands([DiagnosticCommand::class]);
        }
    }
}
