# Distribution and reproducible builds

The checked-in Composer name `diarsa/laravel-go-pdf` is provisional until ownership/Packagist registration is confirmed. Version 0.1.0-alpha.1 is not a published stable release.

Use Go 1.27.4, the committed module checksums, PHP 8.4/8.5 and a clean checkout:

```sh
cd engine
go mod download
go mod verify
cd ..
php scripts/build-binaries.php
composer archive --format=zip --dir=build
```

Each build sets CGO_ENABLED=0, -trimpath, -buildvcs=false and removes symbols/build IDs. The engine embeds a version/protocol constant; update it together with BinaryResolver, the build script, changelog and manifest when releasing. Pin the Go toolchain, architecture levels and source/dependency graph when comparing reproducible bytes. Compare two independent builds and their SHA-256 manifests before claiming reproducible release artifacts.

The all-platform build includes Linux amd64/arm64, Darwin amd64/arm64 and Windows amd64. A development platform-only build overwrites the manifest to list only built platforms; it is not a complete release distribution. No requests compile or download a binary. The resolver selects a platform, verifies the package manifest's version/protocol and checksum, rejects symlink files, and repairs executable permissions only after hashing. The doctor additionally invokes --version to check actual metadata.

The GitHub workflow is manual and produces a Composer archive and provenance-attested binaries as reviewable artifacts. It never creates a release or pushes a repository. Publishing requires explicit maintainer authorization. Attach an authenticated manifest/signature or verified GitHub attestation for the actual repository identity; no arbitrary public URL is trusted. SHA-256 stored alongside a binary cannot protect against replacing both the binary and manifest. Composer's package/source trust and artifact provenance remain essential.

Raw binaries are bundled, with compression supplied by Composer's ZIP distribution. A native-only variant avoids HTML initialization for reports, and the full variant handles HTML. Platform-specific Composer dependencies lack automatic architecture selection; optional download installers cannot satisfy immediate offline installation on their own. Dependency-level Composer scripts and unrestricted plugins are not used.

Development caches, vendor, benchmark PDFs and build outputs are excluded from Composer archives. License texts for bundled Go dependencies accompany the distribution.

The final build generates two variants per platform: `go-pdf-{platform}` for HTML-capable rendering and `go-pdf-native-{platform}` for native/table requests. Both are bundled and selected automatically by mode. The native variant removes HTML engine initialization from report workloads. The resolver accepts an explicit full-engine override for all modes if its digest matches the manifest; a native-only override cannot render HTML. This increases archive size while keeping the primary large-report process lightweight.

## HTML dependency licensing

The PHP package and original native serializer are MIT licensed. The full HTML engine includes `benoitkugler/textprocessing` under **LGPL-2.1**, alongside MIT/BSD dependencies. It must not be described as an entirely permissive MIT binary. Native-only binaries do not link textprocessing. All upstream license texts are included in docs/licenses, including the LGPL text. Keep modification/relinking possible: build scripts, protocol and an explicit engine path are available, and a rebuilt package can regenerate its checksum manifest.

The artifact workflow also prepares a source snapshot containing engine sources and all vendored runtime dependencies, with build scripts and notices. Preserve that matching source artifact with the binary distribution and perform a release license review before public redistribution. No public binary release has been issued in this session. If a distributor requires exclusively permissive dependencies, the HTML adapter is not currently suitable; removing/replacing the legacy textprocessing dependency requires an additional architecture change.

The current local all-platform Composer archive is approximately 55 MiB compressed (about 147 MiB of executables unpacked), largely due to the experimental HTML engine. Native binaries are approximately 3.5–3.8 MiB each. Bundling every platform is an installation-size trade-off; it is not described as a tiny Composer download.

The build script explicitly uses `-mod=mod` for release builds so a development vendor tree does not silently change build mode. To relink with modified vendored dependencies from the matching source snapshot, build the CLI directly with `go build -mod=vendor` (and `-tags=native_only` for that variant), then regenerate the trusted package's checksum manifest. This source-development workflow is distinct from installing the unchanged production package.

A local maintenance copy of webrender is included under engine/third_party/webrender for the repeated-justify cache fix. Go's replace directive selects it for builds/tests. Preserve this directory in source artifacts; its upstream BSD license and provenance note are retained. The binary-source workflow includes both this copy and the vendored runtime dependencies.
