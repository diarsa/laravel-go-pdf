package document

import (
	"math"

	bo "github.com/benoitkugler/webrender/html/boxes"
	mt "github.com/benoitkugler/webrender/matrix"
)

// ContentBounds returns the conservative border-box extent of laid-out content
// in CSS pixels. Root canvas backgrounds are excluded; page-margin content,
// images, borders and transformed descendants are included.
func (d Page) ContentBounds() [4]fl {
	bounds := [4]fl{fl(math.Inf(1)), fl(math.Inf(1)), fl(math.Inf(-1)), fl(math.Inf(-1))}
	var visit func(bo.Box, mt.Transform)
	visit = func(box bo.Box, parent mt.Transform) {
		fields := box.Box()
		if transform, ok := getMatrix(box); ok {
			parent = mt.Mul(parent, transform)
		}
		root := box.Type() == bo.PageT || (fields.Element != nil && (fields.Element.Data == "html" || fields.Element.Data == "body"))
		if !root && fields.BorderWidth() > 0 && fields.BorderHeight() > 0 {
			r := rectangleAabb(parent, fl(fields.BorderBoxX()), fl(fields.BorderBoxY()), fl(fields.BorderWidth()), fl(fields.BorderHeight()))
			bounds[0], bounds[1] = min(bounds[0], r[0]), min(bounds[1], r[1])
			bounds[2], bounds[3] = max(bounds[2], r[2]), max(bounds[3], r[3])
		}
		for _, child := range box.AllChildren() {
			visit(child, parent)
		}
	}
	visit(d.pageBox, mt.Identity())
	if math.IsInf(float64(bounds[0]), 1) {
		return [4]fl{0, 0, d.Width, d.Height}
	}
	// Allow for glyph overhangs and border anti-aliasing beyond the layout box.
	return [4]fl{bounds[0] - 2, bounds[1] - 2, bounds[2] + 2, bounds[3] + 2}
}
