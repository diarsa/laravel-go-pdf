// Package native implements a deliberately small, incremental business document layout.
package native

import (
	"bytes"
	"context"
	"errors"
	"fmt"
	"io"
	"math"
	"strings"
	"unicode"

	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
	"github.com/diarsa/laravel-go-pdf/engine/internal/security"
	qrcode "github.com/skip2/go-qrcode"
)

type Renderer struct {
	ctx        context.Context
	cfg        protocol.Config
	pdf        *Writer
	font       *Font
	assets     *security.Assets
	w, h, y    float64
	margins    [4]float64
	content    bytes.Buffer
	pages      int
	events     int
	columns    []string
	repeat     bool
	pageImages map[int]bool
	images     map[[32]byte]int
}

func Render(ctx context.Context, in io.Reader, out io.Writer, c protocol.Config) (int, error) {
	w, h, e := c.Dimensions()
	if e != nil {
		return 0, e
	}
	r := &Renderer{ctx: ctx, cfg: c, pdf: NewWriter(out, c.Limits.OutputBytes, c.Compression), w: w, h: h, margins: [4]float64{40, 40, 40, 40}, assets: &security.Assets{Roots: c.AllowedPaths, Limits: c.Limits}, images: make(map[[32]byte]int)}
	if len(c.Margins) != 0 {
		if len(c.Margins) != 4 {
			return 0, errors.New("margins must be [top,right,bottom,left]")
		}
		copy(r.margins[:], c.Margins)
	}
	for _, m := range r.margins {
		if m < 0 || math.IsNaN(m) || math.IsInf(m, 0) {
			return 0, errors.New("invalid margin")
		}
	}
	if w-r.margins[1]-r.margins[3] < 72 || h-r.margins[0]-r.margins[2] < 72 {
		return 0, errors.New("margins leave insufficient content area")
	}
	if c.Header != "" && r.margins[0] < 30 || (c.Footer != "" || c.PageNumber) && r.margins[2] < 30 {
		return 0, errors.New("headers and footers require at least 30 point margins")
	}
	var data []byte
	if c.Font != "" {
		data, e = r.assets.Read(c.Font)
		if e != nil {
			return 0, e
		}
	}
	r.font, e = newFont(r.pdf, data)
	if e != nil {
		return 0, e
	}
	if e = r.start(); e != nil {
		return 0, e
	}
	reader := protocol.NewReader(in, c.Limits)
	ended := false
	for {
		var event protocol.Event
		e = reader.Next(&event)
		if e == io.EOF {
			break
		}
		if e != nil {
			return 0, e
		}
		if ended {
			return 0, errors.New("record after end")
		}
		if event.Type == "end" {
			ended = true
			continue
		}
		if e = ctx.Err(); e != nil {
			return 0, e
		}
		if e = r.event(event); e != nil {
			return 0, e
		}
		if r.content.Len() > 8<<20 || r.events > 10000 {
			return 0, errors.New("page content budget exceeded")
		}
		if r.pdf.err != nil {
			return 0, r.pdf.err
		}
	}
	if !ended {
		return 0, errors.New("missing end record; truncated input")
	}
	if e = r.flush(); e != nil {
		return 0, e
	}
	if e = r.font.finish(r.pdf); e != nil {
		return 0, e
	}
	return r.pages, r.pdf.Close()
}
func (r *Renderer) start() error {
	if r.pages >= r.cfg.Limits.Pages {
		return errors.New("page count limit exceeded")
	}
	r.pages++
	r.y = r.margins[0]
	r.events = 0
	r.pageImages = make(map[int]bool)
	if r.cfg.Header != "" {
		if e := r.text(r.cfg.Header, r.margins[3], max(12, r.margins[0]-18), 10); e != nil {
			return e
		}
	}
	footer := r.cfg.Footer
	if r.cfg.PageNumber {
		if footer != "" {
			footer += " | "
		}
		footer += fmt.Sprintf("Page %d", r.pages)
	}
	if footer != "" {
		return r.text(footer, r.margins[3], r.h-max(12, r.margins[2]-18), 9)
	}
	return nil
}
func (r *Renderer) flush() error {
	var resources strings.Builder
	fmt.Fprintf(&resources, "/Font << /F1 %d 0 R >> /XObject << ", r.font.id)
	for id := range r.pageImages {
		fmt.Fprintf(&resources, "/I%d %d 0 R ", id, id)
	}
	resources.WriteString(">>")
	r.pdf.Page(r.w, r.h, r.content.Bytes(), resources.String())
	r.content.Reset()
	return r.pdf.err
}
func (r *Renderer) newPage() error {
	if e := r.flush(); e != nil {
		return e
	}
	return r.start()
}
func (r *Renderer) available() float64 { return r.w - r.margins[1] - r.margins[3] }
func (r *Renderer) bottom() float64    { return r.h - r.margins[2] }
func (r *Renderer) text(s string, x, y, size float64) error {
	if size < 1 || size > 200 {
		return errors.New("font size must be 1..200 points")
	}
	// Native text has no shaping/bidi engine. Fail rather than produce misleading text.
	for _, v := range s {
		if unicode.IsControl(v) || unicode.IsMark(v) || unicode.Is(unicode.Cf, v) || (unicode.IsLetter(v) && !unicode.In(v, unicode.Latin, unicode.Greek, unicode.Cyrillic, unicode.Han, unicode.Hiragana, unicode.Katakana, unicode.Hangul)) {
			return errors.New("text requires shaping; use HTML mode")
		}
	}
	width, err := r.font.width(s, size)
	if err != nil {
		return err
	}
	if x < 0 || y < 0 || x+width > r.w || y+size > r.h {
		return errors.New("text extends beyond page bounds")
	}
	encoded, e := r.font.encode(s)
	if e != nil {
		return e
	}
	fmt.Fprintf(&r.content, "BT /F1 %.3f Tf 1 0 0 1 %.3f %.3f Tm <%s> Tj ET\n", size, x, r.h-y-size, encoded)
	return nil
}
func (r *Renderer) wrap(s string, width, size float64) ([]string, error) {
	if len(s) > 65536 {
		return nil, errors.New("text block limit exceeded")
	}
	var lines []string
	for _, paragraph := range strings.Split(strings.ReplaceAll(s, "\r\n", "\n"), "\n") {
		line := ""
		lineWidth := 0.
		for _, ch := range paragraph {
			if ch == '\t' {
				ch = ' '
			}
			cw, e := r.font.width(string(ch), size)
			if e != nil {
				return nil, e
			}
			if cw > width {
				return nil, errors.New("glyph wider than available width")
			}
			if lineWidth+cw > width && line != "" {
				lines = append(lines, line)
				line = ""
				lineWidth = 0
			}
			line += string(ch)
			lineWidth += cw
		}
		lines = append(lines, line)
	}
	return lines, nil
}
func (r *Renderer) paragraph(s string, size float64) error {
	if size*1.4 > r.bottom()-r.margins[0] {
		return errors.New("text line exceeds page content height")
	}
	lines, e := r.wrap(s, r.available(), size)
	if e != nil {
		return e
	}
	for _, line := range lines {
		if r.y+size*1.4 > r.bottom() {
			if e = r.newPage(); e != nil {
				return e
			}
		}
		if e = r.text(line, r.margins[3], r.y, size); e != nil {
			return e
		}
		r.y += size * 1.4
	}
	r.y += 6
	return nil
}
func (r *Renderer) row(cells []string, header bool) error {
	if len(r.columns) == 0 || len(cells) != len(r.columns) {
		return errors.New("table row must match defined columns")
	}
	width := r.available() / float64(len(cells))
	height := 20.
	lines := make([][]string, len(cells))
	for i, s := range cells {
		l, e := r.wrap(s, width-8, 10)
		if e != nil {
			return e
		}
		lines[i] = l
		height = max(height, float64(len(l))*14+8)
	}
	headerHeight := 0.
	if !header && r.repeat {
		headerHeight = r.headerHeight()
	}
	if height+headerHeight > r.bottom()-r.margins[0] {
		return errors.New("table row exceeds a page; split the row explicitly")
	}
	if r.y+height > r.bottom() {
		if e := r.newPage(); e != nil {
			return e
		}
		if !header && r.repeat {
			if e := r.row(r.columns, true); e != nil {
				return e
			}
		}
	}
	for i, l := range lines {
		x := r.margins[3] + float64(i)*width
		if header {
			fmt.Fprintf(&r.content, "q 0.92 g %.3f %.3f %.3f %.3f re f Q\n", x, r.h-r.y-height, width, height)
		}
		fmt.Fprintf(&r.content, "0.5 w %.3f %.3f %.3f %.3f re S\n", x, r.h-r.y-height, width, height)
		for j, s := range l {
			if e := r.text(s, x+4, r.y+4+float64(j)*14, 10); e != nil {
				return e
			}
		}
	}
	r.y += height
	return nil
}
func (r *Renderer) headerHeight() float64 {
	height := 20.
	for _, c := range r.columns {
		l, e := r.wrap(c, r.available()/float64(len(r.columns))-8, 10)
		if e != nil {
			return math.Inf(1)
		}
		height = max(height, float64(len(l))*14+8)
	}
	return height
}
func (r *Renderer) event(e protocol.Event) error {
	r.events++
	for _, v := range []float64{e.X, e.Y, e.Width, e.Height, e.Size} {
		if math.IsNaN(v) || math.IsInf(v, 0) || math.Abs(v) > 14400 {
			return errors.New("invalid event dimension")
		}
	}
	switch e.Type {
	case "paragraph", "text", "heading":
		size := e.Size
		if size == 0 {
			size = 11
			if e.Type == "heading" {
				size = 20
			}
		}
		if size < 1 || size > 200 {
			return errors.New("invalid text size")
		}
		return r.paragraph(e.Text, size)
	case "table":
		if len(e.Columns) < 1 || len(e.Columns) > 32 {
			return errors.New("table requires 1..32 columns")
		}
		r.columns = e.Columns
		r.repeat = e.Repeat
		return r.row(r.columns, true)
	case "row":
		return r.row(e.Cells, false)
	case "page_break":
		return r.newPage()
	case "line":
		fmt.Fprintf(&r.content, "q 0.5 w %.3f %.3f m %.3f %.3f l S Q\n", e.X, r.h-e.Y, e.X+e.Width, r.h-e.Y-e.Height)
	case "rectangle":
		if e.Width <= 0 || e.Height <= 0 {
			return errors.New("invalid rectangle")
		}
		fmt.Fprintf(&r.content, "q 0.5 w %.3f %.3f %.3f %.3f re S Q\n", e.X, r.h-e.Y-e.Height, e.Width, e.Height)
	case "watermark":
		r.content.WriteString("q 0.85 g\n")
		if err := r.text(e.Text, r.margins[3], r.h/2, 32); err != nil {
			return err
		}
		r.content.WriteString("Q\n")
	case "image":
		return r.image(e)
	case "qr":
		if len(e.Text) > 2048 {
			return errors.New("QR data too large")
		}
		q, err := qrcode.New(e.Text, qrcode.Medium)
		if err != nil {
			return errors.New("invalid QR data")
		}
		bits := q.Bitmap()
		size := e.Width
		if size <= 0 {
			size = 100
		}
		if r.y+size > r.bottom() {
			if err = r.newPage(); err != nil {
				return err
			}
		}
		cell := size / float64(len(bits))
		r.content.WriteString("q 0 g\n")
		for y, row := range bits {
			for x, b := range row {
				if b {
					fmt.Fprintf(&r.content, "%.3f %.3f %.3f %.3f re f\n", r.margins[3]+float64(x)*cell, r.h-r.y-float64(y+1)*cell, cell, cell)
				}
			}
		}
		r.content.WriteString("Q\n")
		r.y += size + 6
	default:
		return errors.New("unsupported native event")
	}
	return nil
}
