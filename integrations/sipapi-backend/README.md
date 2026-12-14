# SIPAPI: Laporan → Invoice with the local Go PDF engine

Target checkout: `/Users/diarsa/baliprov/sipapi-backend`.
Target page: `/admin/report/invoice`.

## Follow-up: upper half and exact Courier New

The initial Go adapter is present in the application checkout. The new layout/font
changes are staged in `invoice-half-page-fonts.patch` and have NOT been applied by
this task: the application directory remains outside the writable workspace.
The package engine and all ten bundled binaries have been updated here.

The follow-up patch changes only the adapter, invoice/receipt Blade styles and optional
`config/report-pdf.php`. It keeps **one invoice per sheet**, fitting its logical
page content into the upper half; no two-up printing is used. Margins are inside
that half, text/images shrink together if necessary, and hyperlinks follow the
same transform. Compact 11px Courier New styles reduce unnecessary shrinking.
The legacy print timestamp flows after the content rather than being fixed at
the bottom of the full logical page, avoiding unnecessary shrinking of short
receipts and recap tables.
The receipt QR has an explicit square size and sufficient column width to stay
readable after proportional shrinking; it is not cropped with object-fit:cover.

It embeds the real Courier New regular, bold, italic and bold italic faces as
data assets. On this local Mac they are read from
`/System/Library/Fonts/Supplemental`. Elsewhere set `INVOICE_COURIER_NEW_PATH` to
an application-controlled folder containing `Courier New.ttf`,
`Courier New Bold.ttf`, `Courier New Italic.ttf` and
`Courier New Bold Italic.ttf`. Missing files cause an explicit error, never a
lookalike substitution. The proprietary font files are not redistributed in
this open-source package; supply files you are entitled to embed.

Apply the follow-up against the already-integrated checkout:

```sh
cd /Users/diarsa/baliprov/sipapi-backend
git apply --check /Users/diarsa/codes/lara-go-pdf/integrations/sipapi-backend/invoice-half-page-fonts.patch
git apply /Users/diarsa/codes/lara-go-pdf/integrations/sipapi-backend/invoice-half-page-fonts.patch
php artisan view:clear
```

Generate a fresh PDF using View PDF; existing S3 PDFs are unchanged. Restart a
dedicated local queue worker for batch jobs after changing the adapter.

Verification uses only synthetic data and fake storage:

```sh
cd /Users/diarsa/codes/lara-go-pdf
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync GO_PDF_SMOKE_PAGES=30 GO_PDF_SMOKE_OUTPUT=half-page/final php integrations/sipapi-backend/smoke.php
swiftc -module-cache-path build/swift-cache integrations/sipapi-backend/check-half-page.swift -o build/half-page/check-half-page
build/half-page/check-half-page build/half-page/final/month.pdf 30 build/half-page/final
build/half-page/check-half-page build/half-page/final/font-proof.pdf 1 build/half-page/fonts
```

PDFKit confirms complete invoice text, actual Courier New PostScript names,
character bounds above the midpoint and no raster ink in the lower half on all
30 pages. All four Courier New styles pass a separate typography fixture.
The same bound checks pass three pages with a 128-character name and
260-character address. First/last invoice QR images decode to the exact test URL.
Representative pages were visually inspected. Identical font subsets now share
resources. The final 30-page fixture is 205,209 bytes with the original bold
weight preserved. A prior regular-weight prototype was 75,548,205 bytes before
font deduplication; these are file-size observations, not constrained-memory or
speed benchmarks.

For a fresh application integration, apply the initial patch below first, then
this follow-up patch. Older verification notes below describe the full-page
baseline before upper-half fitting.

The local package is already present in SIPAPI's composer.json and linked under vendor/diarsa/laravel-go-pdf. No Composer update or migration is needed for this patch.

## Changes

- Controller and queued batch job use the same InvoiceReportPdf adapter instead of Snappy.
- Existing Summary, Perbulan, Rekapitulasi, Reprint Bukti Bayar and combined-report templates/data are retained.
- QR is embedded as PNG bytes generated from the existing BaconQrCode matrix (with PHP zlib, no GD/Imagick); no HTTP/S3 asset fetch is enabled and no QR image upload is needed.
- Header logo uses an allowlisted local file only when the Go adapter supplies `goPdf`; other reports retain their existing behavior.
- Invalid `line-height:auto` is replaced with `normal` in the invoice template. The package now accepts standard semantic header/footer elements, with automated tests.
- PDF uploads use the package's file stream API; response JSON, filenames, signed URLs, QR destination links and batch input order remain intact.
- PHP's memory_limit is no longer raised to 1 GiB by this report request.

## Verification performed

Synthetic data only. No real customer data, database access, notification delivery or S3 upload was used.

```sh
cd /Users/diarsa/codes/lara-go-pdf
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync php integrations/sipapi-backend/smoke.php
```

This loads the actual application Blade templates/helpers with staged changes, in a neutral Testbench application, and generates five real Go PDFs:

- Summary: 1 page.
- Perbulan: 2 pages.
- Combined: 2 pages.
- Reprint Bukti Bayar: 1 page.
- Rekapitulasi: 1 page.

PDFKit independently confirmed expected page counts and extracted customer/amount text. Representative pages were rasterized for layout/QR/logo review. The actual stream upload + signed iframe response was tested using Storage::fake('s3'). PHP syntax checks passed. The patch passes `git apply --check` against the current working tree and does not touch the user's existing Composer or demo-route changes.

## Application step

The current task's writable root is `/Users/diarsa/codes/lara-go-pdf`; the SIPAPI application is outside it. The initial integration is now present in SIPAPI, applied outside this task. Only the follow-up layout/font patch at the top remains staged. To let the coding task apply that follow-up and verify it in the real browser, open/add `/Users/diarsa/baliprov/sipapi-backend` as a writable workspace.

For a fresh checkout without the initial integration, review and apply the original patch first (do not reapply it to the current checkout):

```sh
cd /Users/diarsa/baliprov/sipapi-backend
git apply --check /Users/diarsa/codes/lara-go-pdf/integrations/sipapi-backend/invoice-go-pdf.patch
git apply /Users/diarsa/codes/lara-go-pdf/integrations/sipapi-backend/invoice-go-pdf.patch
php artisan go-pdf:doctor
```

After application, click View PDF on `/admin/report/invoice` and test all four options. This uses the existing application S3 storage flow; the smoke test above uses fake storage instead. Restart only the relevant local queue worker so it loads the updated job for batches of more than five connections. Do not signal a shared/production queue for a local trial.

The underlying Go HTML engine remains experimental/buffered; this integration does not turn arbitrary large Blade reports into native NDJSON streaming.

Raster review of the SVG QR prototype exposed an unreadable-looking image; the first independent Vision attempt was blocked by an ANE runtime error, so it did not establish payload correctness. It was replaced with lossless PNG generated from the existing QR matrix, with a four-module quiet zone and integer scaling. The final rasterized PDF QR must decode to the exact verification URL; see qrcheck/main.go (development-only Go decoder). This does not enable external assets or suppress engine warnings.

The final PNG source and the rasterized Summary/Receipt PDF pages at 216 DPI were independently decoded using gozxing v0.1.1, with exact verification-URL matches. The decoder lives in its own development module, excluded from Composer distributions. macOS Vision/CoreImage decoders were unavailable under the sandbox; no success is attributed to them.

## Repeated monthly pages: justification regression

The Go engine's repeated-justify cache bug has been corrected in the package itself. Because SIPAPI links the package directory, the rebuilt bundled engine is picked up on the next generation request; no application-template workaround disabling justify is used.

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync GO_PDF_SMOKE_PAGES=30 GO_PDF_SMOKE_OUTPUT=justify-regression/after php integrations/sipapi-backend/smoke.php
swiftc integrations/sipapi-backend/check-pagination.swift -o build/justify-regression/check-pagination
build/justify-regression/check-pagination build/justify-regression/after/month.pdf 30 build/justify-regression/after
```

The old binary fails with text beyond the printable width from page 2. The fixed binary passes all 30 pages; representative pages 1, 16 and 30 are rasterized. Existing PDFs already stored in S3 are unchanged: generate a fresh PDF from View PDF to test the new engine.
