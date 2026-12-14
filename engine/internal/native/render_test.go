package native

import (
	"bytes"
	"context"
	"encoding/base64"
	"fmt"
	"image"
	"image/color"
	"image/png"
	"io"
	"strings"
	"testing"

	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
)

func testConfig() protocol.Config {
	return protocol.Config{Protocol: 1, Mode: "native", Paper: "a4", Limits: protocol.DefaultLimits()}
}
func TestPaginationAndRecords(t *testing.T) {
	var in, out bytes.Buffer
	fmt.Fprintln(&in, `{"type":"table","columns":["ID","Description"],"repeat":true}`)
	for i := 0; i < 1000; i++ {
		fmt.Fprintf(&in, "{\"type\":\"row\",\"cells\":[\"%d\",\"Transaction\"]}\n", i)
	}
	fmt.Fprintln(&in, `{"type":"end"}`)
	pages, e := Render(context.Background(), &in, &out, testConfig())
	if e != nil {
		t.Fatal(e)
	}
	if pages < 20 {
		t.Fatalf("expected pagination, got %d", pages)
	}
	b := out.String()
	if !strings.HasPrefix(b, "%PDF-1.7") || !strings.HasSuffix(b, "%%EOF\n") {
		t.Fatal("bad PDF")
	}
	if n := strings.Count(b, "/Type /Page "); n != pages {
		t.Fatalf("page tree %d != %d", n, pages)
	}
	if n := strings.Count(b, "<00370055004400510056004400460057004C00520051>"); n != 1000 {
		t.Fatalf("missing or duplicated transaction text: %d", n)
	}
}
func TestFailClosed(t *testing.T) {
	for _, input := range []string{`{"type":"unknown"}` + "\n", `{"type":"text","text":"secret","extra":1}` + "\n", `{"type":"text","text":"שלום"}` + "\n" + `{"type":"end"}` + "\n", `{"type":"table","columns":["A"]}` + "\n" + `{"type":"row","cells":["1","2"]}` + "\n", `{"type":"end"}` + "\n" + `{"type":"text","text":"discarded"}` + "\n"} {
		if _, e := Render(context.Background(), strings.NewReader(input), io.Discard, testConfig()); e == nil {
			t.Errorf("accepted malformed input %q", input)
		}
	}
}
func TestLimitsAndCancellation(t *testing.T) {
	c := testConfig()
	c.Limits.Pages = 1
	if _, e := Render(context.Background(), strings.NewReader("{\"type\":\"page_break\"}\n{\"type\":\"end\"}\n"), io.Discard, c); e == nil {
		t.Fatal("page limit ignored")
	}
	c = testConfig()
	c.Limits.OutputBytes = 100
	if _, e := Render(context.Background(), strings.NewReader("{\"type\":\"end\"}\n"), io.Discard, c); e == nil {
		t.Fatal("output limit ignored")
	}
	ctx, cancel := context.WithCancel(context.Background())
	cancel()
	if _, e := Render(ctx, strings.NewReader("{\"type\":\"text\",\"text\":\"cancelled\"}\n"), io.Discard, testConfig()); e == nil {
		t.Fatal("cancel ignored")
	}
}
func FuzzNative(f *testing.F) {
	f.Add("{\"type\":\"text\",\"text\":\"Hello\"}\n{\"type\":\"end\"}\n")
	f.Fuzz(func(t *testing.T, s string) {
		c := testConfig()
		c.Limits.InputBytes = 8192
		c.Limits.Pages = 2
		c.Limits.OutputBytes = 1 << 20
		_, _ = Render(context.Background(), strings.NewReader(s), io.Discard, c)
	})
}
func BenchmarkRows(b *testing.B) {
	var in strings.Builder
	in.WriteString("{\"type\":\"table\",\"columns\":[\"ID\",\"Amount\"],\"repeat\":true}\n")
	for i := 0; i < 1000; i++ {
		fmt.Fprintf(&in, "{\"type\":\"row\",\"cells\":[\"%d\",\"100.00\"]}\n", i)
	}
	in.WriteString("{\"type\":\"end\"}\n")
	source := in.String()
	b.ReportAllocs()
	for b.Loop() {
		if _, e := Render(context.Background(), strings.NewReader(source), io.Discard, testConfig()); e != nil {
			b.Fatal(e)
		}
	}
}

func TestImagesQRShapesAndUnicode(t *testing.T) {
	var pngData bytes.Buffer
	img := image.NewRGBA(image.Rect(0, 0, 2, 2))
	img.Set(0, 0, color.RGBA{R: 255, A: 255})
	if err := png.Encode(&pngData, img); err != nil {
		t.Fatal(err)
	}
	input := "{\"type\":\"text\",\"text\":\"Café € Ελληνικά Русский\"}\n" +
		"{\"type\":\"image\",\"source\":\"data:image/png;base64," + base64.StdEncoding.EncodeToString(pngData.Bytes()) + "\",\"width\":20}\n" +
		"{\"type\":\"qr\",\"text\":\"invoice-001\"}\n" +
		"{\"type\":\"line\",\"x\":40,\"y\":200,\"width\":100}\n" +
		"{\"type\":\"rectangle\",\"x\":40,\"y\":210,\"width\":100,\"height\":20}\n" +
		"{\"type\":\"watermark\",\"text\":\"DRAFT\"}\n{\"type\":\"end\"}\n"
	var out bytes.Buffer
	if _, err := Render(context.Background(), strings.NewReader(input), &out, testConfig()); err != nil {
		t.Fatal(err)
	}
	if !bytes.Contains(out.Bytes(), []byte("/Subtype /Image")) {
		t.Fatal("image omitted")
	}
}
