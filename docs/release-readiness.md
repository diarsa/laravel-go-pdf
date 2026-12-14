# Stable-release gate

This checkout is an alpha implementation, not a completed stable certification. Features are implemented rather than stubs, but evidence remains incomplete for the requested production definition of done.

## Verified locally

- PHP 8.5.12 with Laravel 13.46/Testbench 11 integration: Blade, facade, lazy iterable rows, file responses, local Storage streaming, local atomic save, semaphore, cancellation, diagnostics, binary checks and request state isolation.
- Native and bounded HTML Go tests, malformed inputs, page/output limits, Unicode examples, fuzz seeds, race detector.
- Native 5,000 pages / 150,000 records: independent PDFKit page parse and complete unique ID extraction, repeating headers and footers. Same record/page check on both native comparison adapters.
- Representative native PDF raster inspection using macOS PDFKit. Automated Go benchmark, CPU/heap profiles and execution trace.
- Ten CGO-disabled engine binaries (native/full variants for five platforms) and versioned checksum manifest. Only the host's macOS ARM64 executable has been executed locally.

See benchmarks/results and the CI workflows for exact reproducible commands. A workflow's existence does not mean it has run.

## Required before stable publication

- Run PHP 8.4/8.5 × Laravel 12/13 CI matrix, Linux Debian/Ubuntu/Alpine execution, AMD64/ARM64, macOS AMD64 and Windows execution/permissions/rename behavior. Laravel 11 security support ended March 12, 2026, and its vulnerable releases are blocked during Composer dependency resolution.
- Run qpdf/Poppler structural, text and visual CI checks and a versioned visual corpus for invoice, mixed layout, long rows, custom fonts, CJK/Arabic, SVG, image bombs and malicious HTML/SVG.
- Expand deterministic cleanup and interrupted-job tests under real PHP-FPM, Horizon/Redis Queue, Octane/Swoole and FrankenPHP. Package state isolation tests do not certify those server lifecycles.
- Test the distributed semaphore against an actual Redis server, lease expiry, host clock failures and worker termination. Test stream uploads against S3 (current test uses Laravel local fake disk).
- Run memory/CPU/disk/concurrency benchmarks under 512 MiB/1 CPU, 1 GiB/1 CPU, 2 GiB/2 CPU; concurrency 1/2/4/8 as safe. Docker daemon is unavailable in this local environment, so none of these are claimed as passed.
- Complete equivalent DomPDF, wkhtmltopdf and Chromium comparison runs. Browser engines may be development-only comparators, never production dependencies. No 2x or 50% claim until measured.
- Measure combined PHP+Go and container high-water memory, real database/driver buffering and cold/warm behavior. Current native process RSS is not combined peak memory.
- Independent review of the new incremental PDF serializer, font embedding and platform asset/open/rename security. Application limits do not replace OS isolation.
- Complete dependency advisory scans and license review for the actual pinned release. Authenticate release artifacts with the actual repository's provenance/signing identity.
- Verify Composer-only install of the exact release archive on all claimed platforms, select/confirm package ownership, register Packagist and publish only with maintainer authorization.

Not yet implemented: native font subsetting/downsampling/complex typography, native column widths/alignment controls and fully constant-memory metadata. These are documented restrictions rather than silent fallbacks. More advanced HTML layout remains upstream-dependent and experimental. The package must not be advertised as a drop-in browser or DomPDF replacement for arbitrary templates.
