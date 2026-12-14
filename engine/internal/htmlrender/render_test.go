package htmlrender

import (
	"bytes"
	"context"
	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
	"io"
	"strings"
	"testing"
)

func TestHTML(t *testing.T) {
	c := protocol.Config{Protocol: 1, Mode: "html", Paper: "a4", Compression: true, Limits: protocol.DefaultLimits(), PageNumber: true}
	var b bytes.Buffer
	pages, e := Render(context.Background(), strings.NewReader(`<h1>Invoice 123</h1><table><tr><td>Service</td><td>125.00</td></tr></table>`), &b, c)
	if e != nil {
		t.Fatal(e)
	}
	if pages != 1 || !bytes.HasPrefix(b.Bytes(), []byte("%PDF-")) {
		t.Fatal("bad output")
	}
	if !bytes.Contains(b.Bytes(), []byte("/ToUnicode")) {
		t.Fatal("HTML text was not painted/embedded")
	}
}
func TestBlockedContent(t *testing.T) {
	c := protocol.Config{Protocol: 1, Mode: "html", Paper: "a4", Limits: protocol.DefaultLimits()}
	for _, s := range []string{`<script>alert(1)</script>`, `<iframe src="file:///etc/passwd"></iframe>`, `<img src="https://example.com/a.png">`, `<p style="unsupported-property:1">Example</p>`, `<img src="file:///etc/passwd">`} {
		if _, e := Render(context.Background(), strings.NewReader(s), io.Discard, c); e == nil {
			t.Errorf("accepted %s", s)
		}
	}
}

func TestSVGAndEmbeddedImage(t *testing.T) {
	c := protocol.Config{Protocol: 1, Mode: "html", Paper: "a4", Compression: true, Limits: protocol.DefaultLimits()}
	source := `<h1>Illustrated report</h1><svg width="100" height="40"><rect width="100" height="40" fill="blue"/></svg><p>Complete</p>`
	var out bytes.Buffer
	if _, err := Render(context.Background(), strings.NewReader(source), &out, c); err != nil {
		t.Fatal(err)
	}
}

func TestMissingGlyphAndActiveAttributes(t *testing.T) {
	c := protocol.Config{Protocol: 1, Mode: "html", Paper: "a4", Limits: protocol.DefaultLimits()}
	for _, s := range []string{`<p>漢字</p>`, `<p onclick="alert(1)">Text</p>`, `<a href="javascript:alert(1)">Text</a>`} {
		if _, e := Render(context.Background(), strings.NewReader(s), io.Discard, c); e == nil {
			t.Errorf("accepted unsupported content %s", s)
		}
	}
}

func TestSemanticInvoiceElements(t *testing.T) {
	c := protocol.Config{Protocol: 1, Mode: "html", Paper: "letter", Compression: true, Limits: protocol.DefaultLimits()}
	var out bytes.Buffer
	if _, err := Render(context.Background(), strings.NewReader(`<header>Invoice header</header><main><section><p>Service payment</p></section></main><footer>Printed locally</footer>`), &out, c); err != nil {
		t.Fatal(err)
	}
	if !bytes.Contains(out.Bytes(), []byte("/ToUnicode")) {
		t.Fatal("semantic invoice text omitted")
	}
}

func TestRepeatedPagesShareEmbeddedFont(t *testing.T) {
	c := protocol.Config{Mode: "html", Paper: "letter", Limits: protocol.DefaultLimits(), FitHalfPage: true}
	source := `<style>body{font-family:Go;font-size:12px}p+p{break-before:page}</style>` + strings.Repeat("<p>Repeated invoice text 123</p>", 30)
	var out bytes.Buffer
	if pages, err := Render(context.Background(), strings.NewReader(source), &out, c); err != nil || pages != 30 {
		t.Fatalf("pages=%d error=%v", pages, err)
	}
	if count := bytes.Count(out.Bytes(), []byte("/FontFile")); count != 1 {
		t.Fatalf("identical font embedded %d times", count)
	}
}
