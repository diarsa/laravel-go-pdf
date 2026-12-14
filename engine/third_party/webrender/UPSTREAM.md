# Local maintenance patch

Base: github.com/benoitkugler/webrender v0.0.15
Module checksum: h1:8OO5eQFSyQ6rgc6yGeIndkHDDDsTGDZTQU8u8X77hnc=
License: BSD-3-Clause; upstream LICENSE retained.

This source copy retains production packages and embedded resources. Upstream
resource fixtures, tests, code generators and macros are omitted. Do not modify
the module cache or rely on an uncommitted Go vendor patch.

Local changes:

- Return independent layout/run/glyph copies from the text layout cache and
  store an independent pristine cache entry on first computation.
- Apply justification as a difference from the already-applied fixed-point
  spacing, so repainting/reusing a line cannot accumulate extra spacing.
- Support explicit bundled family fallbacks in font queries, after the requested
  family. An application-provided @font-face with the exact name takes priority.
- Normalize GoText font descriptors, glyph widths and bounding boxes using the
  OpenType units-per-em value so PDF readers receive valid 1000-unit metrics.
- html/document/bounds.go exposes conservative laid-out content bounds for fitting
  each logical page into the upper half of its own sheet. Border boxes,
  transformed descendants and margin content are included; canvas backgrounds
  are excluded. The main package applies the PDF transform and link mapping.

Regression tests are in the main engine's internal/htmlrender directory.
The fix preserves CSS text-align:justify; it does not silently switch alignment.
