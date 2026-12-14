# Security policy

Report vulnerabilities privately through the repository's security advisory mechanism once a public repository is configured. Do not place real invoices, credentials or document contents in issues. No public security contact or response SLA has been established for this unreleased alpha.

The process runs as the calling PHP user; the package never escalates privileges. Deploy as non-root. Commands use argument arrays. Remote resources and JavaScript are disabled. Asset reads are constrained to application-configured roots, reject symlinks below them, check regular files and byte/pixel budgets before raster decoding. Nested CSS/SVG loads use the same fetcher. Private temporary directories and bounded records/output help contain accidental resource exhaustion.

Input, output, pages, per-line bytes, assets, pixels, process deadlines and disk spool budgets are configurable. These are application controls, not hard isolation guarantees. The HTML backend is experimental and buffers layout, so malicious CSS/SVG can spend CPU or memory before a page-count check. Use a dedicated unprivileged container with a hard memory/CPU/PID/disk limit, no network and read-only asset mounts for adversarial inputs. Portable file canonicalization cannot prevent all concurrent path replacement races; hostile tenants must not write allowlisted directories, binary manifests or executables.

Checksums authenticate bytes against the trusted package manifest, not against a separate release authority. Obtain packages from a trusted channel and verify provenance/signatures outside the request path. Logging strips upstream warning text, and successful native stdout contains only protocol/page metadata. Do not enable application middleware that logs HTML/NDJSON payloads. Exception messages are generic and contain no intentional document data.

Symfony Process is stopped/reaped on normal failures. The CLI has a deadline and cancellation signals. Forced worker termination can leave partial jobs and a child until its deadline. Drain workers before stale-file cleanup; never delete active semaphore inode files. See deployment.md.
