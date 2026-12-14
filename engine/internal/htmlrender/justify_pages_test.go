package htmlrender

import (
	"io"
	"reflect"
	"sort"
	"strings"
	"testing"

	"github.com/benoitkugler/go-weasyprint/pdf"
	"github.com/benoitkugler/webrender/backend"
	"github.com/benoitkugler/webrender/html/document"
	"github.com/benoitkugler/webrender/html/tree"
	"github.com/benoitkugler/webrender/logger"
	"github.com/benoitkugler/webrender/utils"
)

type drawnLine struct {
	Text       string
	X, Y, Size backend.Fl
	Glyphs     []backend.TextGlyph
}
type pageGeometry struct {
	*pdf.Output
	pages [][]drawnLine
}
type geometryPage struct {
	backend.Page
	output *pageGeometry
	index  int
}

func (o *pageGeometry) AddPage(l, t, r, b backend.Fl) backend.Page {
	p := o.Output.AddPage(l, t, r, b)
	o.pages = append(o.pages, nil)
	return &geometryPage{Page: p, output: o, index: len(o.pages) - 1}
}
func (p *geometryPage) DrawText(texts []backend.TextDrawing) {
	for _, td := range texts {
		line := drawnLine{Text: string(td.Text), X: td.X, Y: td.Y, Size: td.FontSize}
		for _, run := range td.Runs {
			line.Glyphs = append(line.Glyphs, run.Glyphs...)
		}
		p.output.pages[p.index] = append(p.output.pages[p.index], line)
	}
	p.Page.DrawText(texts)
}
func TestRepeatedJustifiedInvoicePagesKeepSameGeometry(t *testing.T) {
	logger.ProgressLogger.SetOutput(io.Discard)
	fc, _ := justificationFixture(t)
	var source strings.Builder
	source.WriteString(`<style>@page{size:letter;margin:28.35pt}body{margin:0;font-family:Go;font-size:13px;line-height:1.35}.invoice+.invoice{page-break-before:always}table{width:100%;border-collapse:collapse}td{padding:0}p{text-align:justify}</style>`)
	for i := 0; i < 30; i++ {
		source.WriteString(`<div class="invoice"><h2>Invoice report</h2><table><tr><td><p>Mohon segera dilunasi di Kantor Pelayanan atau melalui Portal Pelanggan <a href="https://example.test/portal">https://example.test/portal</a>, atau bisa juga melalui bank terdekat selambat-lambatnya tanggal dua puluh lima setiap bulan. Apabila tagihan rekening tersebut sampai akhir masa pembayaran masih belum dilunasi, akan dikenakan denda. Demikian disampaikan dan atas kerjasamanya diucapkan terima kasih.</p></td></tr></table></div>`)
	}
	parsed, err := tree.NewHTML(utils.InputString(source.String()), "", nil, "print")
	if err != nil {
		t.Fatal(err)
	}
	doc := document.Render(parsed, nil, false, fc)
	if len(doc.Pages) != 30 {
		t.Fatalf("got %d pages, want 30", len(doc.Pages))
	}
	out := &pageGeometry{Output: pdf.NewOutput()}
	doc.Write(out, 1, nil)
	sortPageGeometry(out.pages)
	if len(out.pages[0]) < 4 {
		t.Fatal("fixture did not produce wrapped justified text")
	}
	for i, page := range out.pages[1:] {
		if !reflect.DeepEqual(out.pages[0], page) {
			for j := range page {
				if j >= len(out.pages[0]) {
					break
				}
				if !reflect.DeepEqual(out.pages[0][j], page[j]) {
					first := out.pages[0][j]
					t.Fatalf("page %d line %d differs: position=(%v,%v)/(%v,%v), glyphs=%d/%d, text=%q/%q", i+2, j, first.X, first.Y, page[j].X, page[j].Y, len(first.Glyphs), len(page[j].Glyphs), first.Text, page[j].Text)
				}
			}
			t.Fatalf("page %d has different text geometry", i+2)
		}
	}
	// Painting the same laid-out document again must also be stable.
	second := &pageGeometry{Output: pdf.NewOutput()}
	doc.Write(second, 1, nil)
	sortPageGeometry(second.pages)
	if !reflect.DeepEqual(out.pages, second.pages) {
		t.Fatal("repainting changed text layout")
	}
}

func sortPageGeometry(pages [][]drawnLine) {
	for _, page := range pages {
		sort.Slice(page, func(i, j int) bool {
			if page[i].Y != page[j].Y {
				return page[i].Y < page[j].Y
			}
			if page[i].X != page[j].X {
				return page[i].X < page[j].X
			}
			return page[i].Text < page[j].Text
		})
	}
}
