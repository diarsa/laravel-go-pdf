# Deployment

Production needs PHP 8.4+, Laravel and the bundled binary. No Go toolchain/runtime, Node/browser, service or external rendering API is needed. Enable proc_open/Symfony Process execution in your PHP hosting environment. Run PHP and its child as a dedicated non-root user. Composer archives include both variants for five platforms; do not strip binaries from vendor/ during image packaging.

## Runtime budgets

Config is merged by the provider and can be overridden with config()->set or a normal application config/go-pdf.php. Config publishing is optional. Defaults are protective budgets, not validated capacities for 512 MiB hosts: one concurrent process, 120 seconds, 512 MiB input/output each, 1 GiB total job spool budget, 5,000 pages, 1 MiB NDJSON line, 8 MiB asset, 16 million raster pixels. HTML also has an absolute 8 MiB input cap. Set smaller input/asset/pixel/page/disk budgets for untrusted templates.

PDF object/page metadata is retained even in incremental mode. Large raster decoding needs several buffers per pixel. HTML layout and PDF model remain buffered and may exhaust memory before the post-layout page check. GOMEMLIMIT is a soft runtime target, not a hard RSS limit; Go may exceed it for runtime, mapped files and non-heap allocations. GOGC and GOMAXPROCS are optional. No tuning is enabled without workload measurements.

Enforce hard memory/CPU/PID/disk limits using containers/cgroups/systemd or the operating system. Process-level byte limits do not reserve filesystem space or account for unrelated jobs. Each job enforces an input+output budget; provision the temp volume for the sum of active jobs and leave room for assets and application/database buffers. A shared lock directory coordinates local workers; a Redis atomic-lock store plus a common lock namespace coordinates multiple hosts. Do not delete/recreate slot files while workers are active: existing flock locks refer to the original inode.

## Queues, Octane and PHP-FPM

Build inside handle(), using serialized IDs/filters rather than a builder or generator in the queue payload. Use backoff on process-capacity exhaustion. Configure queue retry_after/Horizon timeout above the PDF timeout plus spool/upload overhead; align HTTP and proxy deadlines too. Set database query timeouts: PHP cannot preempt a generator blocked inside a database call. A cancellation callback can check application-managed job cancellation state. Normal exceptions/timeouts stop and reap the child; forced termination cannot guarantee finally/destructor execution. The CLI has its own deadline and handles SIGTERM/SIGINT, but an abrupt parent death can leave it running until that deadline. No child launches descendants.

Create a fresh builder per request and release it after upload/save. A factory can be retained because it owns no document state. State-isolation integration tests pass; full Octane/Swoole/FrankenPHP/FPM and Horizon shutdown behavior still requires deployment tests. File responses own their temporary file until sendContent completes; disable X-Sendfile/X-Accel handling for them. With reverse-proxy offload the server might read after PHP cleanup, which is unsupported.

## Stale temporary jobs

Private job directories clean on ordinary exceptions and object destruction; PDF partial files are also removed. OOM, SIGKILL or power loss can leave files behind. No automatic command races active jobs by deleting their files. On deployment/maintenance, drain workers, confirm no renderer is running and remove stale `job-*` directories under the configured dedicated temp root. Never point temp_path at a general application storage directory or share its writable contents with hostile users. go-pdf:clear-cache is intentionally a no-op because there is no persistent cache; it does not remove active job state.

## Docker

See examples/Dockerfile and benchmarks/compose.yaml. Production example installs no renderer dependencies; it expects a complete Composer distribution. Set USER to an unprivileged UID and create writable storage/bootstrap/cache owned by that user. Linux builds use CGO_ENABLED=0 and should not depend on glibc, but Debian/Ubuntu/Alpine execution tests remain a stable-release gate.

The benchmark compose file constrains the isolated native workload. A 512 MiB container is not proof that a full Laravel application plus database/report jobs fits in 512 MiB. Record container memory.peak and OOM events separately from the child RSS.

## Laravel Cloud

Keep bundled binaries in the Composer deployment. Place job temp files in an instance-local writable storage directory; no shared filesystem is necessary for temporary PDFs. Persist final files to configured Laravel Storage/S3 using disk()->save(). Ephemeral disks disappear on redeployment, so do not use local save as durable cross-instance storage. If multiple instances share a resource pool, use an atomic cache lock store with a common namespace. Confirm native process execution, executable permissions and writable disk quotas on your selected runtime with go-pdf:doctor. Actual Laravel Cloud deployment has not been performed here.
