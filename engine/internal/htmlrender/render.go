// Package htmlrender wraps the buffered webrender layout engine with fail-closed
// asset access and warning handling. It is intentionally separate from NDJSON.
package htmlrender

import (
	"bytes"
	"context"
	"errors"
	"fmt"
	"io"
	"mime"
	"path/filepath"
	"strings"
	"sync"

	"github.com/benoitkugler/go-weasyprint/pdf"
	"github.com/benoitkugler/webrender/html/document"
	"github.com/benoitkugler/webrender/html/tree"
	"github.com/benoitkugler/webrender/logger"
	"github.com/benoitkugler/webrender/utils"
	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
	"github.com/diarsa/laravel-go-pdf/engine/internal/security"
	"golang.org/x/net/html"
)

// Upstream loggers are global. Each CLI handles one document. Serialize calls in
// library tests too, and never retain or expose warning text (may contain input).
var renderMu sync.Mutex

type warningSink struct{ count int }

func (w *warningSink) Write(b []byte) (int, error) { w.count++; return len(b), nil }

type cappedWriter struct {
	w    io.Writer
	left int64
}

func (w *cappedWriter) Write(b []byte) (int, error) {
	if int64(len(b)) > w.left {
		return 0, errors.New("output size limit exceeded")
	}
	n, e := w.w.Write(b)
	w.left -= int64(n)
	return n, e
}
func cssString(s string) string {
	return "\"" + strings.NewReplacer("\\", "\\\\", "\"", "\\\"", "\n", "\\a ", "\r", "").Replace(s) + "\""
}
func Render(ctx context.Context, in io.Reader, out io.Writer, c protocol.Config) (int, error) {
	renderMu.Lock()
	defer renderMu.Unlock()
	sink := &warningSink{}
	logger.ProgressLogger.SetOutput(io.Discard)
	logger.WarningLogger.SetOutput(sink)
	defer logger.WarningLogger.SetOutput(io.Discard)
	b, e := io.ReadAll(io.LimitReader(in, min(c.Limits.InputBytes, 8<<20)+1))
	if e != nil {
		return 0, errors.New("input read failed")
	}
	if int64(len(b)) > min(c.Limits.InputBytes, 8<<20) {
		return 0, errors.New("HTML input exceeds buffered mode limit (8 MiB maximum)")
	}
	if e = preflight(b); e != nil {
		return 0, e
	}
	w, h, e := c.Dimensions()
	if e != nil {
		return 0, e
	}
	margins := []float64{40, 40, 40, 40}
	if len(c.Margins) != 0 {
		if len(c.Margins) != 4 {
			return 0, errors.New("invalid margins")
		}
		margins = c.Margins
	}
	for _, m := range margins {
		if m < 0 || m > 14400 {
			return 0, errors.New("invalid margins")
		}
	}
	assets := &security.Assets{Roots: c.AllowedPaths, Limits: c.Limits}
	failed := false
	fetch := func(u string) (utils.RemoteRessource, error) {
		if e := ctx.Err(); e != nil {
			return utils.RemoteRessource{}, e
		}
		b, e := assets.Read(u)
		if e != nil {
			failed = true
		}
		return utils.RemoteRessource{Content: bytes.NewReader(b), MimeType: mime.TypeByExtension(filepath.Ext(u)), RedirectedUrl: u}, e
	}
	fontConfig, e := bundledFonts()
	if e != nil {
		return 0, e
	}
	parsed, e := tree.NewHTML(utils.InputString(string(b)), c.BaseURL, fetch, "print")
	if e != nil {
		return 0, errors.New("HTML parse failed")
	}
	footer := cssString(c.Footer)
	if c.PageNumber {
		footer += " ' ' counter(page)"
	}
	css := fmt.Sprintf("html {font-family: Go} @page {size: %.3fpt %.3fpt; margin: %.3fpt %.3fpt %.3fpt %.3fpt; @top-center { content: %s; font-family: Go } @bottom-center {content: %s; font-family: Go}}", w, h, margins[0], margins[1], margins[2], margins[3], cssString(c.Header), footer)
	sheet, e := tree.NewCSSDefault(utils.InputString(css))
	if e != nil {
		return 0, errors.New("page configuration failed")
	}
	doc := document.Render(parsed, []tree.CSS{sheet}, false, fontConfig)
	if len(doc.Pages) > c.Limits.Pages {
		return 0, errors.New("page count limit exceeded")
	}
	if e = ctx.Err(); e != nil {
		return 0, e
	}
	output := &checkedOutput{Output: pdf.NewOutput()}
	pages := len(doc.Pages)
	if c.FitHalfPage {
		slots, err := newSlotOutput(output, doc.Pages, w, h, margins)
		if err != nil {
			return 0, err
		}
		doc.Write(slots, 1, nil)
		slots.flush()
	} else {
		doc.Write(output, 1, nil)
	}
	if output.invalid {
		return 0, errors.New("a rendered font lacks required glyphs")
	}
	if failed {
		return 0, errors.New("an asset was blocked or invalid")
	}
	if sink.count > 0 {
		return 0, errors.New("HTML/CSS produced unsupported content or rendering warnings; consult compatibility documentation")
	}
	result := output.Finalize()
	e = result.Write(&cappedWriter{out, c.Limits.OutputBytes}, nil)
	return pages, e
}
func preflight(b []byte) error {
	z := html.NewTokenizer(bytes.NewReader(b))
	tokens := 0
	depth := 0
	allowed := " html head body meta title style link header footer main section article aside nav address figure figcaption div span p br hr h1 h2 h3 h4 h5 h6 strong b em i u s small sub sup pre code blockquote ul ol li dl dt dd table caption colgroup col thead tbody tfoot tr th td img a svg g path rect line circle ellipse polygon polyline text tspan defs lineargradient radialgradient stop clippath use symbol "
	for {
		t := z.Next()
		if t == html.ErrorToken {
			if z.Err() == io.EOF {
				return nil
			}
			return errors.New("invalid HTML")
		}
		tokens++
		if tokens > 200000 {
			return errors.New("HTML token limit exceeded")
		}
		if t == html.StartTagToken || t == html.SelfClosingTagToken {
			token := z.Token()
			if !strings.Contains(allowed, " "+strings.ToLower(token.Data)+" ") {
				return errors.New("unsupported HTML element")
			}
			for _, attr := range token.Attr {
				if strings.HasPrefix(strings.ToLower(attr.Key), "on") || (attr.Key == "href" && strings.HasPrefix(strings.ToLower(strings.TrimSpace(attr.Val)), "javascript:")) {
					return errors.New("active HTML content is forbidden")
				}
			}
			if t == html.StartTagToken {
				depth++
				if depth > 10000 {
					return errors.New("HTML nesting limit exceeded")
				}
			}
		} else if t == html.EndTagToken {
			depth = max(0, depth-1)
		}
	}
}
