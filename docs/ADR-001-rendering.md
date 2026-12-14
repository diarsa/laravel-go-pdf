# ADR 001: separate buffered HTML and incremental native rendering

Status: accepted for experimental 0.1.0-alpha.1; stable-release gates remain open.
Research date: 2026-12-14. All dependencies are pinned in go.mod/go.sum. Local measurements are in benchmarks/results; no upstream marketing benchmark is treated as our result.

## Evidence and alternatives

| Candidate | Actual role and license | Evidence and decision |
|---|---|---|
| [go-weasyprint](https://github.com/benoitkugler/go-weasyprint), v0.0.16 | HTML/CSS to PDF, BSD-3-Clause | Official README explicitly calls it alpha. [main.go](https://github.com/benoitkugler/go-weasyprint/blob/v0.0.16/main.go) parses HTML, lays out all pages, constructs an in-memory PDF, then serializes. Selected ONLY for bounded HTML workloads; no streaming claim. |
| [webrender](https://github.com/benoitkugler/webrender), v0.0.15 | Pure-Go HTML/CSS/SVG layout, BSD-3-Clause | Existing CSS parser, cascade, print layout, tables, pagination, SVG and go-text shaping avoid inventing a browser. Official README warns about breaking changes. Its URL fetcher and loggers require strict adapters. |
| [signintech/gopdf](https://github.com/signintech/gopdf), v0.39.1 | Native PDF drawing, MIT | A recent tagged release was available (2026-12-12), but this alone does not establish a maintenance SLA. Source GoPdf.pdfObjs and content caches retain document objects; WritePdf serializes later. No HTML/CSS engine. Benchmarked in isolated development module; rejected for unbounded-page production mode. |
| [go-pdf/fpdf](https://github.com/go-pdf/fpdf), v0.9.0 | Native PDF drawing, MIT | GitHub marks it archived (2025-03-04). HTMLBasic is not a CSS layout engine; pages accumulate in memory. Benchmarked as a mature native baseline, not selected. |
| [pdfcpu](https://github.com/pdfcpu/pdfcpu) | PDF manipulation, validation, Apache-2.0 | Useful independent development validator, not an HTML layout solution. Avoid adding an entire parser/optimizer to production solely for merging buffered page batches. |
| [UniPDF](https://github.com/unidoc/unipdf) | Native PDF tooling, commercial EULA/license key | Licensing does not fit a frictionless MIT Composer distribution; not selected. No performance measurements made. |

Additional emerging wrappers and renderers were discovered; they are not treated as mature production replacements merely because their README advertises HTML support. No runtime wrapper around wkhtmltopdf, Chromium, or external services is used. No benchmark ranking is claimed for libraries we did not run.

## Decision

Use webrender + go-weasyprint's PDF backend for Mode A. Supply bundled Go fonts, no system font scan, a single fail-closed resource fetcher, print styles, a bounded HTML input (8 MiB absolute cap), process deadline and output cap. Any upstream rendering warning rejects the result with a generic diagnostic, so unsupported CSS or dropped resources cannot quietly yield a successful invoice. Warnings may contain private text, so their content is never logged. This improves safety but is deliberately strict: fix the template against the compatibility matrix rather than globally suppress warnings.

For Modes B/C, use a small purpose-built PDF serializer and business document layout, not a new HTML/CSS engine. This exception is justified by the existing native candidates retaining page content. Fonts are parsed using x/image/sfnt; bundled Go Regular is embedded as a Type0/CIDFontType2 font with a ToUnicode map. Native mode has no complex-script shaping; it rejects known shaping-sensitive scripts and missing glyphs. The HTML path uses go-text. The native font is currently embedded in full, not subsetted. That creates an approximately 70 KB compressed fixed overhead; it avoids holding the document or rewriting earlier pages. HTML backend performs its own font processing.

Native pages and resources are emitted directly to a private partial PDF file. The cross-reference table and page references remain O(number of objects/pages), while only one page's drawing commands are buffered. This is incremental PDF serialization, not constant-memory PDF metadata and not an HTTP chunk stream. The PDF becomes readable only after its final cross-reference/trailer is written. PNG/JPEG resources deduplicate by content digest; PNG transparency is flattened to white, JPEG data is passed through. Compression uses a reused zlib writer. No goroutine pool is justified for sequential pagination.

PHP incrementally spools NDJSON, then passes a file resource as stdin to Symfony Process. This is disk-spooled row streaming: records are never accumulated by the package, but rendering begins after the input spool completes. The Go process parses one record at a time. Spooling avoids a generator/database cursor being coupled to child pipe backpressure and supports reliable cleanup and bounded disk accounting. No daemon is started.

## Distribution

Bundle all five executable files and a versioned SHA-256 manifest in a Composer artifact. Composer's distribution archive compresses them. This increases download size, but works without dependency scripts, first-request downloads, plugins, Go, or a service. Alternative platform Composer packages have no standard automatic OS/CPU dependency selector. Release downloads require an explicit installation step and cannot meet the zero-configuration objective alone. The optional install command only validates the bundle and repairs executable permissions after hashing.

Manifest checksums detect accidental/tampered binary bytes against the package's trusted manifest. They do not authenticate a manifest replaced together with binaries. CI builds can attach GitHub provenance; consumers must verify it against the actual repository identity before deploying artifacts. No signing key, Packagist registration, or public release has been created in this checkout.

## Limits and release gates

The alpha cannot claim browser-level compatibility or stable-release readiness. HTML layout can exceed memory limits before the post-layout page-count check; only process/container isolation provides a hard memory ceiling. Local memory limits and deadline checks supplement this. Filesystem checks assume allowlisted asset directories are not concurrently writable by hostile tenants; portable canonicalization alone cannot eliminate all path races. For adversarial inputs use a separate unprivileged container with read-only allowlisted assets.

Native text, tables, shapes, images and QR have tests. HTML tables, images, SVG and complex scripts need the complete visual corpus before a stable compatibility guarantee. Queue/Octane tests establish package state isolation, not a full real-server lifecycle certification. Linux constrained container results, S3/Redis server tests, Windows execution, Darwin AMD64 execution and framework/PHP combinations must be executed before announcing stable support. See release-readiness.md.

## Prototype correctness finding

The first v0.0.14 prototype produced structurally valid HTML PDFs with no text when using FontConfigurationGotext: text/draw.CreateFirstLine only handled Pango. This was caught by independent PDFKit extraction, not by a PDF signature/page-count test. The selected v0.0.16 go-weasyprint / v0.0.15 webrender pair implements the Gotext drawing path. Bundled fonts must also be registered through FontConfigurationGotext.AddFontFace, which stores bytes for PDF embedding; FontMap.AddFont alone leaves the PDF adapter trying to reopen a synthetic filename. Tests now require embedded ToUnicode text maps and independent extracted text, and a backend wrapper rejects missing shaped glyphs, including nested drawing groups.

## Native startup optimization

Native/table jobs resolve a separate `native_only` build of the same CLI automatically. It does not import the HTML layout/font engine, avoiding HTML package initialization and reducing startup RSS and binary size. The full HTML-capable build remains bundled for Mode A. Both have the same protocol/version and their own SHA-256 entry. Distribution now contains two variants per platform (ten executables), a deliberate download-size trade-off for lower report-process memory. Benchmark results identify the exact executable hash; full-build startup numbers must not be mixed with the native-only build.

## License review finding

Reviewing actual root LICENSE files identified LGPL-2.1 in textprocessing (v0.0.6). Pure Go does not imply a permissive license. The full HTML binary therefore has additional redistribution obligations; the standalone native variant avoids this dependency. The package's own MIT code remains separately identified. A matching vendored source snapshot is prepared alongside distribution artifacts, with stable publication blocked on a full release license review. Source: https://github.com/benoitkugler/textprocessing/blob/v0.0.6/LICENSE.

## Justification cache correction (2026-12-14)

A repeated invoice paragraph using text-align:justify drifted horizontally on later pages. Direct tests against pinned upstream v0.0.15 confirmed two defects: cached FirstLine values shared mutable layouts/glyph slices, and ApplyJustification added spacing again on each paint. A synthetic 30-page SIPAPI invoice failed an independent PDFKit character-bound check on page 2.

The engine now replaces webrender with a source-maintained copy at engine/third_party/webrender, preserving its BSD-3-Clause license and production embedded assets. UPSTREAM.md records origin/checksum and the restricted change in text/engine_gotext.go. Cached layouts are copied with independent run/glyph buffers; applied justification is tracked in fixed-point units and only a spacing delta is applied. CSS justify remains enabled. The module cache is never patched and a local Go replace makes the fix effective in normal builds/tests as well as binary releases.

Regression tests prove cache independence, idempotent application/reset, identical 30-page text/glyph geometry and stable repainting of the same document. The actual 30-page Blade invoice passes independent complete-text and every-character width checks after the fix. First/middle/last pages are raster-reviewed. Native mode does not use this layout engine.
