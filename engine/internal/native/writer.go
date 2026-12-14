package native

import (
	"bytes"
	"compress/zlib"
	"errors"
	"fmt"
	"io"
)

// Writer emits each page immediately. Only object offsets and page references
// grow with document length; no previous page content is retained.
type Writer struct {
	w        io.Writer
	offset   int64
	offsets  []int64
	pages    []int
	max      int64
	err      error
	compress bool
	zipper   *zlib.Writer
	zipped   bytes.Buffer
}

func NewWriter(w io.Writer, max int64, compression bool) *Writer {
	p := &Writer{w: w, max: max, offsets: []int64{0, 0, 0}, compress: compression}
	p.raw([]byte("%PDF-1.7\n%\xe2\xe3\xcf\xd3\n"))
	return p
}
func (p *Writer) raw(b []byte) {
	if p.err != nil {
		return
	}
	if int64(len(b)) > p.max-p.offset {
		p.err = errors.New("output size limit exceeded")
		return
	}
	n, e := p.w.Write(b)
	p.offset += int64(n)
	p.err = e
	if n != len(b) && e == nil {
		p.err = io.ErrShortWrite
	}
}
func (p *Writer) reserve() int { p.offsets = append(p.offsets, 0); return len(p.offsets) - 1 }
func (p *Writer) object(id int, b []byte) {
	p.offsets[id] = p.offset
	p.raw(fmt.Appendf(nil, "%d 0 obj\n", id))
	p.raw(b)
	p.raw([]byte("\nendobj\n"))
}
func (p *Writer) Object(b []byte) int { id := p.reserve(); p.object(id, b); return id }
func (p *Writer) Stream(dict string, b []byte, compression bool) int {
	filter := ""
	if compression && p.compress {
		p.zipped.Reset()
		if p.zipper == nil {
			p.zipper, _ = zlib.NewWriterLevel(&p.zipped, zlib.DefaultCompression)
		} else {
			p.zipper.Reset(&p.zipped)
		}
		_, e := p.zipper.Write(b)
		if e == nil {
			e = p.zipper.Close()
		}
		if e != nil {
			p.err = e
		}
		b = p.zipped.Bytes()
		filter = " /Filter /FlateDecode"
	}
	id := p.reserve()
	p.offsets[id] = p.offset
	p.raw(fmt.Appendf(nil, "%d 0 obj\n<< %s /Length %d%s >>\nstream\n", id, dict, len(b), filter))
	p.raw(b)
	p.raw([]byte("\nendstream\nendobj\n"))
	return id
}
func (p *Writer) Page(w, h float64, content []byte, resources string) {
	stream := p.Stream("", content, true)
	id := p.Object(fmt.Appendf(nil, "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.3f %.3f] /Resources << %s >> /Contents %d 0 R >>", w, h, resources, stream))
	p.pages = append(p.pages, id)
}
func (p *Writer) Close() error {
	var kids bytes.Buffer
	for _, id := range p.pages {
		fmt.Fprintf(&kids, "%d 0 R ", id)
	}
	p.object(2, fmt.Appendf(nil, "<< /Type /Pages /Count %d /Kids [%s] >>", len(p.pages), kids.String()))
	p.object(1, []byte("<< /Type /Catalog /Pages 2 0 R >>"))
	xref := p.offset
	p.raw(fmt.Appendf(nil, "xref\n0 %d\n0000000000 65535 f \n", len(p.offsets)))
	for _, offset := range p.offsets[1:] {
		if offset > 9999999999 {
			return errors.New("PDF offset limit exceeded")
		}
		p.raw(fmt.Appendf(nil, "%010d 00000 n \n", offset))
	}
	p.raw(fmt.Appendf(nil, "trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", len(p.offsets), xref))
	return p.err
}
