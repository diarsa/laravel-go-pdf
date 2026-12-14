package htmlrender

import (
	"github.com/benoitkugler/go-weasyprint/pdf"
	"github.com/benoitkugler/webrender/backend"
	"github.com/benoitkugler/webrender/matrix"
	"github.com/benoitkugler/webrender/text"
)

// Intercept actual shaped glyphs, including opacity/pattern groups. Missing
// glyphs must fail rather than silently disappear from a financial document.
type checkedOutput struct {
	*pdf.Output
	invalid bool
	glyphs  int
	fonts   map[fontKey]backend.Font
}

type fontKey struct {
	origin      text.FontOrigin
	description backend.FontDescription
}

// The upstream painter creates a font wrapper for each line. Canonicalize it
// for the PDF backend so identical faces/sizes share one embedded font subset.
func (c *checkedOutput) font(f backend.Font) backend.Font {
	if c.fonts == nil {
		c.fonts = make(map[fontKey]backend.Font)
	}
	key := fontKey{f.Origin(), f.Description()}
	if existing, ok := c.fonts[key]; ok {
		return existing
	}
	c.fonts[key] = f
	return f
}

func (c *checkedOutput) AddPage(l, t, r, b backend.Fl) backend.Page {
	p := c.Output.AddPage(l, t, r, b)
	return &checkedPage{Page: p, canvas: &checkedCanvas{Canvas: p, check: c}}
}

type checkedPage struct {
	backend.Page
	canvas *checkedCanvas
}

func (p *checkedPage) DrawText(t []backend.TextDrawing) { p.canvas.DrawText(t) }
func (p *checkedPage) AddFont(f backend.Font, b []byte) *backend.FontChars {
	return p.canvas.AddFont(f, b)
}
func (p *checkedPage) NewGroup(x, y, w, h backend.Fl) backend.Canvas {
	return p.canvas.NewGroup(x, y, w, h)
}
func (p *checkedPage) DrawWithOpacity(a backend.Fl, g backend.Canvas) { p.canvas.DrawWithOpacity(a, g) }
func (p *checkedPage) State() backend.GraphicState                    { return p.canvas.State() }

type checkedCanvas struct {
	backend.Canvas
	check *checkedOutput
}

func (c *checkedCanvas) AddFont(f backend.Font, b []byte) *backend.FontChars {
	return c.Canvas.AddFont(c.check.font(f), b)
}

func (c *checkedCanvas) DrawText(texts []backend.TextDrawing) {
	for _, t := range texts {
		for i := range t.Runs {
			r := &t.Runs[i]
			r.Font = c.check.font(r.Font)
			for _, g := range r.Glyphs {
				c.check.glyphs++
				if g.Glyph == 0 || g.Glyph == 0xffffffff {
					c.check.invalid = true
				}
			}
		}
	}
	c.Canvas.DrawText(texts)
}
func (c *checkedCanvas) NewGroup(x, y, w, h backend.Fl) backend.Canvas {
	return &checkedCanvas{Canvas: c.Canvas.NewGroup(x, y, w, h), check: c.check}
}
func unwrap(c backend.Canvas) backend.Canvas {
	if v, ok := c.(*checkedCanvas); ok {
		return v.Canvas
	}
	return c
}
func (c *checkedCanvas) DrawWithOpacity(a backend.Fl, g backend.Canvas) {
	c.Canvas.DrawWithOpacity(a, unwrap(g))
}
func (c *checkedCanvas) State() backend.GraphicState { return checkedState{c.Canvas.State()} }

type checkedState struct{ backend.GraphicState }

func (s checkedState) SetAlphaMask(c backend.Canvas) { s.GraphicState.SetAlphaMask(unwrap(c)) }
func (s checkedState) SetColorPattern(c backend.Canvas, w, h backend.Fl, m matrix.Transform, stroke bool) {
	s.GraphicState.SetColorPattern(unwrap(c), w, h, m, stroke)
}
