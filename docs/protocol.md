# Engine protocol v1

Engine version and protocol are independent. The PHP package pins both in BinaryResolver and the binary manifest; incompatible versions fail. stdout contains one bounded JSON metadata object; stderr contains a generic structured error, without raw document contents or upstream warning text. Exit 0 means completed output; nonzero means no committed output. Do not consume partial files.

```
go-pdf --version
go-pdf --config /private/job/config.json --input - --output /private/job/output.pdf --timeout 120s
```

Config: protocol=1, mode=html|native|table, paper, orientation, optional custom width/height, margins [top,right,bottom,left] in points, header/footer text, page_number, compression, allowed_paths, base_url, optional native font, and all limits from config/go-pdf.php except PHP-only temp_bytes. Config JSON must have one object and no unknown fields. Output must not exist before invocation. Private partial output is flushed, fsynced, closed and renamed in the output directory.

HTML mode reads bounded raw UTF-8 HTML. Native and table modes read one JSON object per line, with an explicit final end record. Unknown fields/events, malformed records, truncated input, row/column mismatches, and extra records after end fail.

HTML also accepts optional `fit_half_page: true`. It preserves logical page count
and physical paper size, fitting each page's content into the top half with
uniform scaling; configured margins apply inside that half. It is rejected for
native/table modes. Default false retains normal full-page painting.

```ndjson
{"type":"heading","text":"Revenue"}
{"type":"table","columns":["ID","Amount"],"repeat":true}
{"type":"row","cells":["INV-001","125.00"]}
{"type":"page_break"}
{"type":"paragraph","text":"End of report","size":11}
{"type":"end"}
```

Other event types: text, image (source/width/height), line and rectangle (x/y/width/height), watermark (text), qr (text/width). Cells are strings; PHP accepts scalar/null values and normalizes them. End-of-file alone is never a success marker. Each line and total input have separate byte limits. Completed pages are immediately serialized; the trailer/xref is emitted only at the end. Memory for object offsets and page references grows with page/object count.
