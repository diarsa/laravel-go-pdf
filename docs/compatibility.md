# Rendering compatibility

This is an experimental native document renderer with a separate, buffered HTML adapter. Blade is rendered by Laravel into a complete HTML string first. Existing templates are reusable only to the extent that their HTML/CSS fits this matrix. No JavaScript executes, and no hidden browser fallback exists.

| Feature | HTML/Blade | Native/table |
|---|---|---|
| Text, paragraphs, headings | Supported for tested Go-font glyphs | Supported; regular font, heading size changes |
| Inline/internal CSS | Supported subset via webrender; warnings fail | Not applicable |
| Local external stylesheets | Allowed roots only; imports use same fetcher | Not applicable |
| Table borders, backgrounds, cell padding | Basic test fixture supported | Equal-width columns, fixed style |
| Automatic pagination/repeating thead | Backend support; corpus needs expansion | Supported, dynamic row height; rows taller than one page rejected |
| Nested tables, rowspan/colspan | Upstream implementation; not yet release-verified | Unsupported |
| Margin, padding, alignment, sizes | Basic business CSS; unsupported rules fail on warnings | Page margins and explicit primitive sizes in points |
| Print rules/page breaks | Backend support; print media selected | Explicit pageBreak and automatic flow |
| Headers/footers/page numbers | Plain text via @page; full CSS page-margin boxes via HTML | Plain text; current page number |
| Standard/custom paper, orientation | Supported, templates can override @page | Supported |
| Local/embedded images | PNG/JPEG/GIF/SVG through checked fetcher; advanced cases experimental | PNG/JPEG; PNG flattened to white |
| Inline SVG | Upstream support, restricted tags; experimental | Unsupported; no hidden rasterization |
| Custom TrueType fonts | @font-face in allowlisted paths | setOptions(['font' => '/allowed/font.ttf']); entire font embedded |
| Unicode | Bundled Go glyphs, custom font + go-text shaping; corpus incomplete | Latin/Greek/Cyrillic tested; missing glyphs and known shaping scripts fail |
| Font weights/italics | Bundled Go and Go Mono regular/bold/italic/bold-italic faces | Regular only |
| Lines/rectangles/watermarks/QR | CSS/SVG subject to subset | Explicit builder primitives; watermark applies to current page |
| Flex/grid/complex positioned layouts | Upstream partial; not certified, avoid for invoices | Explicit coordinates only |
| Forms/iframe/object/embed/media/canvas/script | Rejected | Unsupported |
| Remote HTTP assets | Always disabled, no opt-in switch in alpha | Always disabled |
| True row streaming | No: HTML DOM, layout and PDF are buffered | Disk-spooled NDJSON input, incremental PDF pages |
| Font subsetting/downsampling | Backend dependent; not a package guarantee | Not yet implemented |
| Tagged PDF/PDF-A/accessibility/signatures | Not guaranteed | Not implemented |

Allowed HTML elements are enforced by preflight; unsupported elements fail. Any upstream warning, missing/blocked asset, invalid CSS or native event fails generation. A renderer cannot infer visual intent: some syntactically valid CSS may be partially interpreted without a warning by upstream. Review representative output before migrating a template; the package does not promise detection of every semantic mismatch. Images require explicit sizing for predictable layout. No document contents or warning text are logged.

Native text wraps at glyph boundaries. It does not yet provide word-aware line breaking, hyphenation, bidi, ligatures, complex-script shaping, inline spans or typographic kerning. Use HTML with a suitable licensed font for advanced text. Supported point sizes are 1–200. Native dimensions are limited to 14,400 points. Very tall rows must be split explicitly to preserve every record.

HTML does not scan operating-system fonts. `Courier New`, `Courier`, and generic
`monospace` fall back to bundled Go Mono when the requested face is unavailable;
Go Mono is a different font. To require the actual Courier New face, provide its
TrueType files through `@font-face` (an allowlisted URL or embedded data URI),
including each weight/style used. An exact custom family takes priority over
the bundled fallback. Missing glyphs and blocked/invalid font sources fail.
Identical font origins/descriptions share an embedded subset across text lines
and PDF pages rather than embedding a new subset for every line.

`HtmlBuilder::fitToHalfPage()` uniformly scales each laid-out logical page into
the upper half of a separate physical sheet, with configured margins inside
that half. The lower half stays empty; pages are never paired. Small content is
not enlarged. Font size and images shrink together if needed. HTML pagination
still happens first: unusually long content may produce multiple logical pages;
this method does not make an arbitrarily long invoice a single logical page.
Use explicit invoice page breaks and compact styles, and validate representative
long names/addresses. The option is intended for business layouts using ordinary
text, tables and sized images, not arbitrary artwork with ink outside its CSS
border boxes (such as filters or text shadows).
