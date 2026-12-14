<?php

// Same data, font, paper and explicit 30-row pagination as the native adapters.
function benchmarkHtml(int $pages, string $fontURL): Generator
{
    yield '<!doctype html><html><head><style>@font-face{font-family:BenchmarkGo;src:url("'.$fontURL.'")} @page{size:A4;margin:40pt} body{margin:0;font-family:BenchmarkGo;font-size:10pt} table{border-collapse:collapse;width:100%;table-layout:fixed} th,td{font-weight:normal;text-align:left;border:0.5pt solid black;padding:4pt;line-height:1} th{background:#ebebeb} .page{page-break-after:always} .last{page-break-after:auto} </style></head><body>';
    for ($page = 0; $page < $pages; $page++) {
        yield '<div class="'.($page === $pages - 1 ? 'last' : 'page').'"><table><thead><tr><th>Record ID</th><th>Description</th><th>Amount</th></tr></thead><tbody>';
        for ($row = 0; $row < 30; $row++) {
            yield '<tr><td>'.sprintf('R%08d', $page * 30 + $row).'</td><td>Service payment</td><td>125.00</td></tr>';
        }
        yield '</tbody></table></div>';
    }
    yield '</body></html>';
}
