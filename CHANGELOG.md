# Changelog

## 0.1.0-alpha.1 (unreleased)

- Added HTML `fitToHalfPage()`: one logical page per sheet, content fitted into the upper half with proportional scaling and matching hyperlink/anchor transforms.
- Added all four Go/Go Mono faces and explicit family fallbacks; exact custom @font-face families take priority. Deduplicated identical HTML font subsets across lines and pages.
- Staged SIPAPI compact invoice styles and real Courier New embedding (regular/bold/italic/bold italic); missing application font files fail explicitly instead of silently substituting.

- Go CLI with protocol v1, bounded HTML adapter and incremental native PDF writer.
- Laravel facade, independent builders, Blade, disk-spooled lazy tables, file-backed responses and Storage streams.
- Local/distributed semaphore adapters, secure asset restrictions, deadlines, cancellation, checksums and diagnostics.
- Reproducible Go comparison adapters, local measurements and PDF record validation.
- Build/test workflows and five native binaries. Stable-release/deployment certification remains incomplete.

### Local SIPAPI integration trial

- Added semantic HTML container support (header/footer/main/section/etc.) with a rendering regression test.
- Staged an application integration patch under integrations/sipapi-backend; it is excluded from Composer distributions.

### HTML justification correction

- Fixed repeated justified paragraphs accumulating word spacing and clipping text on subsequent invoice pages.
- Isolated cached text layout/run/glyph state and made repeated justification application idempotent using a documented local maintenance patch of webrender v0.0.15.
- Added cache-isolation, repainting and 30-page glyph-geometry regressions; independently checked complete text and printable-width bounds on every page of a 30-page SIPAPI fixture.
