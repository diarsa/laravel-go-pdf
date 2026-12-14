# laravel-go-pdf

A Laravel package with a pure-Go PDF CLI. No daemon, Go runtime, browser, Node.js or remote API is used in production. Designed for invoices and large tabular reports.

**Status: experimental 0.1.0-alpha.1, not a stable production release.** Native and Blade rendering work and have automated tests. A local 5,000-page/150,000-record report has passed independent page-count and record-completeness validation. The complete stable-release gates, constrained Linux benchmarks and deployment matrix are still open. No speed or memory advantage over DomPDF is claimed without equivalent measurements. See [release readiness](docs/release-readiness.md), [architecture research](docs/ADR-001-rendering.md) and [measured results](benchmarks/README.md).

## Installation

The intended public package name is `diarsa/laravel-go-pdf`; it has not been published to Packagist. A release distribution bundles checksummed Linux AMD64/ARM64, macOS AMD64/ARM64 and Windows AMD64 engines. Composer distribution archives include binaries, so consumers require neither a compiler nor dependency scripts. No executable is downloaded during a request.

Once published:

```sh
composer require diarsa/laravel-go-pdf
php artisan go-pdf:doctor
```

For this development checkout, use a Composer path repository pointing to this directory (a built-in platform binary is included), or build the engines with Go 1.27.5 and `php scripts/build-binaries.php`. Auto-discovery registers `GoPdfServiceProvider`. Config publishing is optional:

```sh
php artisan vendor:publish --tag=go-pdf-config
```

PHP 8.4/8.5 and Laravel 11/12/13 constraints are declared. CI currently tests Laravel 12/13; Laravel 11 reached end of security support on March 12, 2026, so its vulnerable versions are blocked by Composer during CI dependency resolution. Locally tested: Laravel 13/PHP 8.5/macOS ARM64.

## Blade and HTML

```php
use GoPdf\Facades\Pdf;

return Pdf::loadView('reports.invoice', ['invoice' => $invoice])
    ->setPaper('a4', 'portrait')
    ->download('invoice.pdf');

return Pdf::loadHtml('<h1>Monthly report</h1><p>Revenue: 125.00</p>')
    ->setPaper('a4', 'landscape')
    ->inline('report.pdf');
```

Blade rendering builds a complete PHP string; the HTML engine builds the whole layout and PDF in Go memory. This path is **buffered**, with a maximum 8 MiB HTML input and configurable process/output/page limits. It is not suitable for thousands of pages. The adapter uses an existing Go CSS print engine, with a documented [compatibility matrix](docs/compatibility.md), strict warnings and fail-closed asset access. Full browser compatibility is not promised.

`loadFile('/allowed/report.html')` reads HTML only from configured allowed paths. Asset URLs must be local file URLs or embedded base64 data. Relative HTML asset URLs resolve against Laravel's `public_path()`; use absolute file URLs in stylesheets and explicit allowlisted font paths. HTTP/S is disabled without an opt-in bypass.

For a form confined to the top half of each sheet, use
`Pdf::loadView('invoice', $data)->setPaper('letter')->fitToHalfPage()`.
Each logical page keeps its own sheet, with proportional shrinking when needed
and an empty lower half. HTML still paginates before fitting; see the
[layout and font limits](docs/compatibility.md). The bundled fonts are Go and
Go Mono. To render actual Courier New, supply its own files via CSS `@font-face`;
font names alone do not load fonts installed on the server.

## Large datasets

```php
return Pdf::table()
    ->title('Invoice Report')
    ->columns(['Invoice Number', 'Customer Name', 'Amount', 'Status'])
    ->rows(Invoice::query()->lazyById(1000)->map(fn ($invoice) => [
        $invoice->number, $invoice->customer_name,
        (string) $invoice->amount, $invoice->status,
    ]))
    ->repeatTableHeader()
    ->setPaper('a4', 'landscape')
    ->pageNumber()
    ->download('invoices.pdf');
```

Generator, LazyCollection, Eloquent `lazy()`, `lazyById()` and `cursor()` satisfy the iterable API. The package consumes each row once into a bounded disk spool, then starts the CLI. Go consumes NDJSON one record at a time and emits completed PDF pages incrementally to disk. Previous page contents are not retained; object offsets, page references, used font glyphs and distinct image identifiers remain in memory. This is **disk-spooled streaming**, not simultaneous database-to-browser streaming or strictly constant total memory.

PDO may buffer an entire result set even when Eloquent uses `cursor()`. Prefer `lazyById()` for large mutable datasets, a stable ordering key and a consistent database snapshot when completeness matters. Do not call `collect()`, `all()` or `toArray()` first. A user-provided chunk loop can `yield` rows from each chunk. Native rows cannot be taller than a page; split unusually large cells explicitly.

## Native documents

```php
return Pdf::document()
    ->setPaper('a4')
    ->setMargins([40, 40, 40, 40]) // points: top, right, bottom, left
    ->heading('Financial Report')
    ->paragraph('Monthly transaction summary')
    ->table(columns: ['Description', 'Amount'], rows: $transactions)
    ->qrCode('https://example.test/invoices/0001', 80)
    ->pageNumber()
    ->download('financial-report.pdf');
```

Additional primitives: `text`, `image`, `line`, `rectangle`, `watermark`, `pageBreak`; coordinates/sizes are in PDF points. Watermark and positioned shapes affect the current page. Headers and footers are plain text and repeated on each page. A custom paper is `[width, height]` in points; named papers are a3/a4/a5/letter/legal. `setOptions` accepts `compression` and a native TrueType `font` path. HTML custom fonts use CSS `@font-face` through the same asset policy. Native text uses bundled Go Regular and lacks shaping/bidi; unsupported glyphs/scripts fail. See [API and memory behavior](docs/API.md).

## Saving and delivery

```php
Pdf::loadView('reports.monthly', $data)
    ->save(storage_path('app/reports/monthly.pdf'));

Pdf::loadView('reports.monthly', $data)
    ->disk('s3')->save('reports/monthly.pdf');
```

Local saves copy to a private sibling file and rename atomically. Laravel Storage receives an open file resource (`put`/writeStream); no full PDF string is used internally. Install Laravel's normal S3 Flysystem adapter for S3. Downloads, `stream()` and `inline()` return a file-backed BinaryFileResponse. Disable X-Sendfile/X-Accel offloading for these temporary responses, since cleanup occurs after PHP sends content. A retained builder reuses its completed file for repeated saves; release it promptly in long-running jobs. Builders freeze their rendering options after rendering. `output()` explicitly allocates the entire PDF as a PHP string; reserve it for small documents.

## Operations and security

A host-local flock semaphore defaults to one process; set `max_concurrent_processes` according to measured workload capacity. Optional `lock_store` selects a Laravel cache store implementing atomic locks (e.g. Redis), with a shared `lock_namespace` across workers/hosts. Capacity exhaustion fails promptly: retry queue jobs with backoff. No Redis server is required for basic generation.

`cancelWhen(fn () => $cancellationToken->cancelled())` checks input generation and child execution. A process deadline, exit-code/protocol validation, bounded diagnostics, private job directories, atomic output, SHA-256 binary checks and deterministic cleanup apply to every render. No request state is kept in singleton services. Graceful failures stop and reap the child. SIGKILL, OOM kills and abruptly terminated hosts can leave temporary files: see [deployment and cleanup](docs/deployment.md).

`GOMEMLIMIT`, `GOGC` and `GOMAXPROCS` remain unset by default; no arbitrary runtime tuning is advertised as optimal. GOMEMLIMIT is a soft Go runtime target, not an OS RSS ceiling. Use cgroups/container limits, unprivileged users and private writable temp storage for untrusted documents. Allowed asset directories must be trusted and read-only to hostile tenants. See [security policy](SECURITY.md).

```sh
php artisan go-pdf:doctor
php artisan go-pdf:version
php artisan go-pdf:install       # verifies bundled bytes; never downloads
php artisan go-pdf:benchmark     # small diagnostic, not a performance certification
php artisan go-pdf:clear-cache   # no persistent cache; leaves active job files intact
```

## Development

```sh
composer install
php scripts/build-binaries.php
composer test
composer analyse
vendor/bin/pint --test
cd engine
go test -race ./...
go vet ./...
go test ./internal/native -run='^$' -fuzz=FuzzNative -fuzztime=20s -parallel=2
```

See [benchmark reproduction](benchmarks/README.md), [protocol](docs/protocol.md), [distribution](docs/distribution.md), [DomPDF migration](docs/migration.md), [examples](examples/) and [dependency notices](THIRD_PARTY_NOTICES.md). CI builds artifacts for review; it does not push or publish releases. MIT licensed.

Licensing distinction: original package code is MIT. The HTML-capable engine also includes an LGPL-2.1 text-processing dependency; matching source/provenance and redistribution obligations are described in docs/distribution.md. The native-only engine uses MIT/BSD dependencies. The build workflow prepares a matching dependency-source artifact for release review.
