# Reproducible benchmarks

Local run: 2026-12-14, Apple M2, macOS ARM64, Go 1.27.4, PHP 8.5.12. These are **unconstrained host measurements**, not 512 MiB/1 CPU guarantees. The native-only CLI was compared with fixed-layout adapters using go-pdf/fpdf v0.9.0 and signintech/gopdf v0.39.1. Raw records, executable manifest hashes and production Go module versions are in [results/local.json](results/local.json).

Each document uses A4 portrait, a bundled Go Regular TrueType font, 30 records/page, three equal columns, table borders, repeated column names, transaction header and numbered confidential footer. Explicit pagination makes record/page correctness comparable. Adapters are not pixel-identical: baseline font baselines/heading fill differ slightly and font subsetting differs. Native mode includes NDJSON parsing and glyph-width layout; fixed native-library adapters draw rows directly. These are suitable business-table workloads, not a general HTML-engine ranking.

Five fresh processes per size; median and nearest-rank p95 (with five observations p95 is the largest sample). No outlier removal. The first invocation can include cold executable page-in/host checks; this small sample mixes cold and warm filesystem state and does not isolate cold-start cost. Timings on a shared host can vary substantially. RSS is collected by an independent Go wait4/rusage harness and normalized to bytes; it is the renderer child, not combined PHP+Go or container memory. Native file serialization is completed/fsynced; the baseline libraries use their normal file writers.

| Pages | Native median s | Native p95 s | Native median RSS MiB | fpdf median s / RSS MiB | gopdf median s / RSS MiB |
|---:|---:|---:|---:|---:|---:|
| 1 | 0.0118 | 0.3442 | 7.84 | 0.0069 / 10.59 | 0.0054 / 7.33 |
| 10 | 0.0162 | 0.0330 | 8.53 | 0.0344 / 12.16 | 0.0161 / 12.55 |
| 100 | 0.1297 | 0.6466 | 11.48 | 0.0505 / 18.42 | 0.0603 / 22.88 |
| 500 | 0.2761 | 0.6764 | 12.52 | 0.3184 / 67.06 | 0.3618 / 77.16 |
| 1,000 | 0.6901 | 1.0851 | 12.31 | 0.2334 / 66.61 | 0.5522 / 125.70 |
| 5,000 | 1.5855 | 1.7368 | 13.03 | 0.7376 / 264.95 | 1.5268 / 539.89 |

Native memory growth remains modest on this fixture. It is slower than fpdf in several cases. No universal 2x speedup, 50% combined-memory improvement over DomPDF, or container-capacity guarantee is claimed. The 5,000-page native PDF is 6,614,017 bytes and the NDJSON spool is 10,104,993 bytes; input+PDF disk is about 15.94 MiB. Native fonts are embedded in full, so tiny documents are larger than subsetted baseline files. Images/fonts/complex content can change capacity substantially.

Final 5,000-page PDFs from all three Go renderers passed independent PDFKit parsing: exactly 5,000 pages, exactly 150,000 unique sequential record IDs, 30 records/page, column header/title/footer text on every page. This validates the final file per adapter, not every repeated sample or pixel identity. Native and HTML representative first pages were rasterized and inspected. qpdf/Poppler validation jobs are prepared in CI but have not run locally (tools unavailable).

## DomPDF diagnostic comparison

DomPDF 3.1.6 is installed only in benchmarks/dompdf, never as a production dependency. Three unconstrained runs at 1/10/100 pages use a local font, matching record content/explicit 30-row page breaks and basic table styling. Raw measurements are in results/dompdf-local.json. Final PDFs passed independent page/record/header/footer checks. Its CSS layout is not pixel-identical to the native serializer. Its timing includes PHP startup, HTML fixture assembly, full DOM/layout and final PDF allocation; native timings exclude the already-generated spool's creation. Therefore do not treat these as equivalent end-to-end Laravel pipeline numbers or publish an unqualified speed ratio.

An initial DomPDF fixture split 30 rows over two pages. Those runs were discarded from comparisons; its line-height was corrected, and the new output's page/record counts were verified before keeping results. Raster review also found a DomPDF header-coordinate mismatch; its title was moved above the table, the runs were repeated, and the independent validator now checks title clearance. Correctness takes precedence over faster wrong output.

A single full Testbench/Laravel native run processed 33,000 generated records (approximately 1,000 pages) through the real package with a PHP memory_limit of 128M: 0.5393 seconds inside the generation/save call, PHP allocator peak 14,680,064 bytes. The independent wrapper measured 0.7304 seconds including bootstrap and child max RSS 44,728,320 bytes for the PHP process. This is a single diagnostic, not a distribution/p95 or simultaneous combined high-water measurement. See results/laravel-local.json. PDO buffering was not exercised.

## Reproduce

From a normal development machine with Go, PHP and Composer:

```sh
composer install
php scripts/build-binaries.php
cd benchmarks/candidates
go build -o ../../build/candidates .
cd ../..
go build -o build/measure benchmarks/measure.go
php benchmarks/run.php 5
php benchmarks/summarize.php

composer install --working-dir=benchmarks/dompdf
# Copy the font from your downloaded x/image module to build/fonts/Go-Regular.ttf.
php benchmarks/run.php 3 1,10,100 dompdf benchmarks/results/dompdf-local.json
```

On macOS, compile the independent validators and check outputs after measurement:

```sh
swiftc benchmarks/validate.swift -o build/validate-pdf
swiftc benchmarks/check-html.swift -o build/check-html
build/validate-pdf build/benchmark-5000/native.pdf 5000 build/native.png
build/validate-pdf build/benchmark-5000/fpdf.pdf 5000
build/validate-pdf build/benchmark-5000/gopdf.pdf 5000
```

On Linux install qpdf and Poppler **for development only**, then use qpdf --check, pdfinfo, pdftotext -layout and benchmarks/validate-text.php. Rasterize selected first/middle/last pages with pdftoppm and compare reviewed fixtures. Do not count PDF structure alone as proof of correct text or layout.

Go CPU/heap/alloc/trace tools:

```sh
cd engine
go test ./internal/native -run='^$' -bench=BenchmarkRows -benchmem -cpuprofile=../build/cpu.prof -memprofile=../build/heap.prof -trace=../build/native.trace
go tool pprof -top ../build/cpu.prof
go tool pprof -alloc_space -top ../build/heap.prof
go tool trace ../build/native.trace
```

A local benchmark with profiles reported 6.83 ms/1,000 rows and approximately 1.59 MB total allocations/iteration, 73,956 allocations. Profiles include harness/GC/runtime effects and vary with compression/settings; total allocations are not peak live heap. The final version adds text-bound checks; rerun when comparing changes rather than assuming these early profiling numbers are final regression thresholds.

The initial /usr/bin/time -l harness could not query macOS kern.clockrate inside the sandbox; its measurements were marked failed and excluded. The current measure.go uses wait4 rusage successfully. Docker's daemon is unavailable locally. The manual Native constrained stress workflow and compose example are prepared for 512 MiB/1 CPU, 1 GiB/1 CPU and 2 GiB/2 CPU with 1/2/4/8 processes; none is represented as executed. It records container memory.peak/events and failures, separate from Go heap/RSS.

Still outstanding: equivalent wkhtmltopdf/Chromium runs, image/SVG/custom-font/complex-text workload distributions, true combined-process/container peaks, constrained host runs, database buffering, concurrent latency/throughput, isolated startup tests and repeated runtime GOMEMLIMIT/GOGC/GOMAXPROCS tuning. Those are explicit release gates; aspirational targets remain unvalidated.
