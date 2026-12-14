package htmlrender

import (
	"errors"
	"math"

	"github.com/benoitkugler/webrender/backend"
	"github.com/benoitkugler/webrender/html/document"
	"github.com/benoitkugler/webrender/matrix"
)

type slotOutput struct {
	backend.Document
	width, height backend.Fl
	transforms    []matrix.Transform
	sourceHeights []backend.Fl
	index         int
	page          backend.Page
	group         backend.Canvas
	regions       [][4]backend.Fl
}

func newSlotOutput(target backend.Document, pages []document.Page, w, h float64, margins []float64) (*slotOutput, error) {
	o := &slotOutput{Document: target, width: backend.Fl(w), height: backend.Fl(h)}
	availableW, availableH := w-margins[1]-margins[3], h/2-margins[0]-margins[2]
	if availableW <= 0 || availableH <= 0 {
		return nil, errors.New("margins leave no printable space in a half-page slot")
	}
	for _, page := range pages {
		b := page.ContentBounds()
		left, top, right, bottom := float64(b[0])*.75, float64(page.Height-b[1])*.75, float64(b[2])*.75, float64(page.Height-b[3])*.75
		if right <= left || top <= bottom || math.IsInf(right-left, 0) || math.IsInf(top-bottom, 0) || math.IsNaN(right-left) || math.IsNaN(top-bottom) {
			return nil, errors.New("invalid laid-out content bounds")
		}
		scale := min(1, availableW/(right-left), availableH/(top-bottom))
		x := margins[3] + (availableW-(right-left)*scale)/2
		y := h - margins[0]
		o.transforms = append(o.transforms, matrix.New(backend.Fl(scale), 0, 0, backend.Fl(scale), backend.Fl(x-scale*left), backend.Fl(y-scale*top)))
		o.sourceHeights = append(o.sourceHeights, page.Height*.75)
		o.regions = append(o.regions, [4]backend.Fl{backend.Fl(margins[3]), backend.Fl(y - availableH), backend.Fl(availableW), backend.Fl(availableH)})
	}
	return o, nil
}

func (o *slotOutput) flush() {
	if o.group != nil {
		o.page.DrawWithOpacity(1, o.group)
		o.group = nil
	}
}
func (o *slotOutput) AddPage(_, _, _, _ backend.Fl) backend.Page {
	o.flush()
	i := o.index
	o.page = o.Document.AddPage(0, 0, o.width, o.height)
	o.page.SetMediaBox(0, 0, o.width, o.height)
	o.page.SetTrimBox(0, 0, o.width, o.height)
	o.page.SetBleedBox(0, 0, o.width, o.height)
	o.group = o.page.NewGroup(0, 0, o.width, o.height)
	r := o.regions[i]
	o.group.Rectangle(r[0], r[1], r[2], r[3])
	o.group.State().Clip(false)
	o.group.State().Transform(o.transforms[i])
	o.index++
	return &slotPage{Canvas: o.group, destination: o.page, transform: o.transforms[i]}
}
func (o *slotOutput) CreateAnchors(pages [][]backend.Anchor) {
	o.flush()
	grouped := make([][]backend.Anchor, len(pages))
	for i, anchors := range pages {
		for _, a := range anchors {
			a.X, a.Y = o.transforms[i].Apply(a.X, a.Y)
			grouped[i] = append(grouped[i], a)
		}
	}
	o.Document.CreateAnchors(grouped)
}
func (o *slotOutput) SetBookmarks(nodes []backend.BookmarkNode) {
	var visit func([]backend.BookmarkNode)
	visit = func(nodes []backend.BookmarkNode) {
		for i := range nodes {
			n := &nodes[i]
			source := n.PageIndex
			n.X, n.Y = o.transforms[source].Apply(n.X*.75, o.sourceHeights[source]-n.Y*.75)
			visit(n.Children)
		}
	}
	visit(nodes)
	o.Document.SetBookmarks(nodes)
}

type slotPage struct {
	backend.Canvas
	destination backend.Page
	transform   matrix.Transform
}

func (p *slotPage) rect(x1, y1, x2, y2 backend.Fl) (backend.Fl, backend.Fl, backend.Fl, backend.Fl) {
	x1, y1 = p.transform.Apply(x1, y1)
	x2, y2 = p.transform.Apply(x2, y2)
	return min(x1, x2), min(y1, y2), max(x1, x2), max(y1, y2)
}
func (p *slotPage) AddInternalLink(x1, y1, x2, y2 backend.Fl, name string) {
	a, b, c, d := p.rect(x1, y1, x2, y2)
	p.destination.AddInternalLink(a, b, c, d, name)
}
func (p *slotPage) AddExternalLink(x1, y1, x2, y2 backend.Fl, url string) {
	a, b, c, d := p.rect(x1, y1, x2, y2)
	p.destination.AddExternalLink(a, b, c, d, url)
}
func (p *slotPage) AddFileAnnotation(x1, y1, x2, y2 backend.Fl, id string) {
	a, b, c, d := p.rect(x1, y1, x2, y2)
	p.destination.AddFileAnnotation(a, b, c, d, id)
}
func (*slotPage) SetMediaBox(_, _, _, _ backend.Fl) {}
func (*slotPage) SetTrimBox(_, _, _, _ backend.Fl)  {}
func (*slotPage) SetBleedBox(_, _, _, _ backend.Fl) {}
