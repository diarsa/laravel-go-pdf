package htmlrender

import (
	"bytes"
	"io"
	"log"
	"testing"

	pr "github.com/benoitkugler/webrender/css/properties"
	"github.com/benoitkugler/webrender/css/validation"
	"github.com/benoitkugler/webrender/text"
	"github.com/benoitkugler/webrender/utils"
	"github.com/go-text/typesetting/fontscan"
	"golang.org/x/image/font/gofont/goregular"
	"golang.org/x/image/math/fixed"
)

func justificationFixture(t *testing.T) (*text.FontConfigurationGotext, *text.TextStyle) {
	t.Helper()
	fc := text.NewFontConfigurationGotext(fontscan.NewFontMap(log.New(io.Discard, "", 0)))
	key := fc.AddFontFace(validation.FontFaceDescriptors{FontFamily: "Go", Src: []pr.TaggedString{{Tag: pr.External, S: "fixture:regular"}}}, func(string) (utils.RemoteRessource, error) {
		return utils.RemoteRessource{Content: bytes.NewReader(goregular.TTF)}, nil
	})
	if key == "" {
		t.Fatal("fixture font initialization failed")
	}
	style := &text.TextStyle{FontDescription: text.FontDescription{Family: []string{"Go"}, Weight: 400, Size: 14}, WhiteSpace: pr.Normal}
	return fc, style
}
func glyphAdvance(layout *text.TextLayoutGotext) fixed.Int26_6 {
	var result fixed.Int26_6
	for _, run := range layout.Line {
		for _, glyph := range run.Glyphs {
			result += glyph.Advance
		}
	}
	return result
}
func TestJustificationDoesNotAccumulateAcrossPaints(t *testing.T) {
	fc, style := justificationFixture(t)
	layout := fc.WrapWordBreak([]rune("repeated invoice paragraph words"), style, 600, false).Layout.(*text.TextLayoutGotext)
	baseline := glyphAdvance(layout)
	layout.SetJustification(4)
	layout.ApplyJustification()
	first := glyphAdvance(layout)
	if first <= baseline {
		t.Fatal("test did not exercise justification")
	}
	for i := 0; i < 30; i++ {
		layout.ApplyJustification()
		if got := glyphAdvance(layout); got != first {
			t.Fatalf("paint %d accumulates spacing: first=%v, got=%v", i+2, first, got)
		}
	}
	layout.SetJustification(0)
	layout.ApplyJustification()
	if got := glyphAdvance(layout); got != baseline {
		t.Fatalf("reset left residual spacing: %v != %v", got, baseline)
	}
}
func TestCachedTextLayoutsDoNotShareJustificationState(t *testing.T) {
	fc, style := justificationFixture(t)
	input := []rune("repeated invoice paragraph words")
	first := fc.WrapWordBreak(input, style, 600, false).Layout.(*text.TextLayoutGotext)
	baseline := glyphAdvance(first)
	second := fc.WrapWordBreak(input, style, 600, false).Layout.(*text.TextLayoutGotext)
	first.SetJustification(7)
	first.ApplyJustification()
	if got := glyphAdvance(second); got != baseline {
		t.Fatalf("cached second occurrence mutated when first was painted: %v != %v", got, baseline)
	}
	third := fc.WrapWordBreak(input, style, 600, false).Layout.(*text.TextLayoutGotext)
	if got := glyphAdvance(third); got != baseline || third.Justification() != 0 {
		t.Fatal("paint polluted reusable text cache")
	}
}
