package native

import (
	"bytes"
	"errors"
	"fmt"
	"sort"
	"unicode/utf16"

	"golang.org/x/image/font"
	"golang.org/x/image/font/gofont/goregular"
	"golang.org/x/image/font/sfnt"
	"golang.org/x/image/math/fixed"
)

type Font struct {
	font *sfnt.Font
	data []byte
	buf  sfnt.Buffer
	used map[rune]sfnt.GlyphIndex
	id   int
}

func newFont(p *Writer, data []byte) (*Font, error) {
	if data == nil {
		data = goregular.TTF
	}
	f, e := sfnt.Parse(data)
	if e != nil {
		return nil, errors.New("invalid TrueType font")
	}
	return &Font{font: f, data: data, used: make(map[rune]sfnt.GlyphIndex), id: p.reserve()}, nil
}
func (f *Font) glyph(r rune) (sfnt.GlyphIndex, error) {
	g, e := f.font.GlyphIndex(&f.buf, r)
	if e != nil || g == 0 {
		return 0, errors.New("font lacks a requested glyph; use a suitable font or HTML shaping mode")
	}
	return g, nil
}
func (f *Font) width(s string, size float64) (float64, error) {
	w := 0.
	for _, r := range s {
		g, e := f.glyph(r)
		if e != nil {
			return 0, e
		}
		a, e := f.font.GlyphAdvance(&f.buf, g, fixed.I(1000), font.HintingNone)
		if e != nil {
			return 0, e
		}
		w += float64(a) / 64 * size / 1000
	}
	return w, nil
}
func (f *Font) encode(s string) (string, error) {
	var b bytes.Buffer
	for _, r := range s {
		g, e := f.glyph(r)
		if e != nil {
			return "", e
		}
		f.used[r] = g
		fmt.Fprintf(&b, "%04X", uint16(g))
	}
	return b.String(), nil
}
func (f *Font) finish(p *Writer) error {
	file := p.Stream(fmt.Sprintf("/Length1 %d", len(f.data)), f.data, true)
	desc := p.Object(fmt.Appendf(nil, "<< /Type /FontDescriptor /FontName /GoPdfFont /Flags 32 /FontBBox [-1000 -1000 3000 3000] /ItalicAngle 0 /Ascent 1000 /Descent -300 /CapHeight 700 /StemV 80 /FontFile2 %d 0 R >>", file))
	runes := make([]rune, 0, len(f.used))
	for r := range f.used {
		runes = append(runes, r)
	}
	sort.Slice(runes, func(i, j int) bool { return runes[i] < runes[j] })
	var cmap, widths bytes.Buffer
	cmap.WriteString("/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /GoPdfUnicode def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n")
	for start := 0; start < len(runes); start += 100 {
		end := min(start+100, len(runes))
		fmt.Fprintf(&cmap, "%d beginbfchar\n", end-start)
		for _, r := range runes[start:end] {
			g := f.used[r]
			fmt.Fprintf(&cmap, "<%04X> <", g)
			for _, v := range utf16.Encode([]rune{r}) {
				fmt.Fprintf(&cmap, "%04X", v)
			}
			cmap.WriteString(">\n")
			a, e := f.font.GlyphAdvance(&f.buf, g, fixed.I(1000), font.HintingNone)
			if e != nil {
				return e
			}
			fmt.Fprintf(&widths, "%d [%.3f] ", g, float64(a)/64)
		}
		cmap.WriteString("endbfchar\n")
	}
	cmap.WriteString("endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend")
	mapping := p.Stream("", cmap.Bytes(), true)
	cid := p.Object(fmt.Appendf(nil, "<< /Type /Font /Subtype /CIDFontType2 /BaseFont /GoPdfFont /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor %d 0 R /CIDToGIDMap /Identity /DW 1000 /W [%s] >>", desc, widths.String()))
	p.object(f.id, fmt.Appendf(nil, "<< /Type /Font /Subtype /Type0 /BaseFont /GoPdfFont /Encoding /Identity-H /DescendantFonts [%d 0 R] /ToUnicode %d 0 R >>", cid, mapping))
	return p.err
}
