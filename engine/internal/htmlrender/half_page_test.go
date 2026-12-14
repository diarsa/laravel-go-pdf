package htmlrender

import (
	"bytes"
	"context"
	"fmt"
	"strings"
	"testing"

	"github.com/benoitkugler/pdf/reader"
	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
)

func TestHalfPagePreservesSheetsAndLinkBounds(t *testing.T) {
	c := protocol.Config{Protocol: 1, Mode: "html", Paper: "letter", FitHalfPage: true, Margins: []float64{28.35, 28.35, 28.35, 28.35}, Limits: protocol.DefaultLimits()}
	var html strings.Builder
	html.WriteString(`<style>body{margin:0;font-family:'Courier New';font-size:12px}.invoice{height:650pt;border:1pt solid black}.invoice+.invoice{break-before:page}</style>`)
	for i := 0; i < 3; i++ {
		fmt.Fprintf(&html, `<div class="invoice"><h2 id="invoice-%d">Invoice %d</h2><p>Invoice text € 20.000</p><a href="https://example.test/payment">Payment link</a></div>`, i, i)
	}
	var out bytes.Buffer
	count, err := Render(context.Background(), strings.NewReader(html.String()), &out, c)
	if err != nil {
		t.Fatal(err)
	}
	if count != 3 {
		t.Fatalf("got %d sheets, want one per invoice", count)
	}
	doc, _, err := reader.ParsePDFReader(bytes.NewReader(out.Bytes()), reader.Options{})
	if err != nil {
		t.Fatal(err)
	}
	pages := doc.Catalog.Pages.Flatten()
	if len(pages) != 3 {
		t.Fatal("physical page count changed")
	}
	for _, p := range pages {
		if p.MediaBox == nil || p.MediaBox.Urx != 612 || p.MediaBox.Ury != 792 {
			t.Fatal("paper size changed")
		}
		if len(p.Annots) != 1 {
			t.Fatal("payment link missing")
		}
		for _, a := range p.Annots {
			if r := a.Rect; r.Lly < 396 || r.Ury > 792 || r.Llx < 28 || r.Urx > 584 {
				t.Fatalf("link outside top half: %+v", r)
			}
		}
	}
	if !bytes.Contains(out.Bytes(), []byte("/ToUnicode")) {
		t.Fatal("font was not embedded")
	}
}

func TestHalfPageRejectsImpossibleMargins(t *testing.T) {
	c := protocol.Config{Mode: "html", Paper: "letter", FitHalfPage: true, Margins: []float64{200, 28, 200, 28}, Limits: protocol.DefaultLimits()}
	if _, err := Render(context.Background(), strings.NewReader("<p>Invoice</p>"), &bytes.Buffer{}, c); err == nil {
		t.Fatal("accepted margins taller than half the paper")
	}
}
