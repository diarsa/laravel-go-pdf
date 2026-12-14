# API and memory behavior

The facade delegates to a stateless PdfFactory. Every load/document/table method creates a new mutable builder. Builders cache their rendered temporary file and reject subsequent render-option mutations. Reuse factories in a worker; create/release builders inside each request/job. Do not serialize a builder or live database cursor into a queue payload; serialize IDs/filter values and construct the builder in handle().

| Methods | Behavior / memory |
|---|---|
| loadView(view, data) | Laravel renders Blade completely in PHP memory, then HTML mode |
| loadHtml(html) | Retains the supplied complete string; maximum 8 MiB HTML |
| loadFile(path) | Checks allowed roots, reads bounded HTML into a string; never fetches a URL |
| document() | Native operations kept in PHP; table iterables are retained lazily |
| table()->columns()->rows(iterable) | No row accumulation by the package; disk spool consumed once |
| title(), repeatTableHeader() | Dedicated table builder options; headers repeat by default |
| text(), paragraph(), heading() | Native flowing text, optional point size |
| table(columns:, rows:, repeat: true) | Native table in a mixed document, equal columns |
| image(source, width, height) | Native PNG/JPEG, flow layout, validated pixel/byte budgets |
| line(x,y,width,height), rectangle(...) | Native absolute coordinates on current page |
| watermark(text) | Light gray text on current page; no rotation/automatic repeat yet |
| qrCode(text,size), pageBreak() | Vector QR with quiet zone; explicit page break |
| setPaper(name or [w,h], orientation) | a3/a4/a5/letter/legal/custom; points |
| setMargins(number or [t,r,b,l]) | Page margins in points |
| fitToHalfPage() | HTML only; fit each logical page proportionally into the top half of its own sheet, lower half blank; layout remains buffered |
| setOptions(['compression'=>bool, 'font'=>path]) | Whitelisted render options; application security limits cannot be overridden per document |
| header(text), footer(text), pageNumber(bool) | Repeated text/current page; no total-page placeholder |
| cancelWhen(callable) | Cooperative PHP cancellation and process termination; not a serialized callback |
| disk(name)->save(path) | Open file resource passed to Laravel Storage; adapter upload semantics apply |
| save(absoluteLocalPath) | Disk copy and atomic rename, including replacement of existing regular destination |
| download(filename) | File-backed attachment response; filename must be a basename |
| inline(filename), stream(filename) | File-backed inline response; full generation finishes before delivery |
| output() | Entire PDF binary as a PHP string; intentional O(PDF bytes) PHP allocation |

Input spooling, CLI rendering and disk usage are bounded separately. `timeout` covers spooling and rendering after input iteration yields control. A blocked user generator/database query cannot be forcibly preempted by a PHP callback: set database and worker-level timeouts too. One temporary input file plus one PDF (renamed from its partial path) and a small config file are kept. Asset buffers and underlying filesystem adapter buffers are additional to PHP/Go page buffers.
