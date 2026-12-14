package htmlrender

import (
	"bytes"
	"strings"
	"testing"

	pr "github.com/benoitkugler/webrender/css/properties"
	"github.com/benoitkugler/webrender/css/validation"
	"github.com/benoitkugler/webrender/text"
	"github.com/benoitkugler/webrender/utils"
	"golang.org/x/image/font/gofont/goregular"
)

func TestBundledMonospaceFacesAndCustomPrecedence(t *testing.T) {
	fc, err := bundledFonts()
	if err != nil {
		t.Fatal(err)
	}
	for _, family := range []string{"Go Mono", "Courier New", "monospace"} {
		for _, weight := range []uint16{400, 700} {
			for _, italic := range []bool{false, true} {
				style := &text.TextStyle{FontDescription: text.FontDescription{Family: []string{family}, Weight: weight, Size: 14}, WhiteSpace: pr.Normal}
				if italic {
					style.Style = text.FSty_Italic
				}
				line := fc.WrapWordBreak([]rune("iiWW 123 €"), style, 600, false).Layout.(*text.TextLayoutGotext)
				location := fc.FontLocation(line.Line[0].Face.Font)
				if !strings.Contains(location.File, "Go Mono") {
					t.Fatalf("%s selected wrong face: %s", family, location.File)
				}
				glyphs := line.Line[0].Glyphs
				if glyphs[0].Advance != glyphs[2].Advance {
					t.Fatal("monospace fallback has unequal character advances")
				}
			}
		}
	}
	// Supplying a real font under the requested family must override its fallback.
	key := fc.AddFontFace(validation.FontFaceDescriptors{FontFamily: "Courier New", FontWeight: pr.IntString{Int: 400}, Src: []pr.TaggedString{{Tag: pr.External, S: "fixture:custom"}}}, func(string) (utils.RemoteRessource, error) {
		return utils.RemoteRessource{Content: bytes.NewReader(goregular.TTF)}, nil
	})
	style := &text.TextStyle{FontDescription: text.FontDescription{Family: []string{"Courier New"}, Weight: 400, Size: 14}, WhiteSpace: pr.Normal}
	line := fc.WrapWordBreak([]rune("custom font override"), style, 600, false).Layout.(*text.TextLayoutGotext)
	if got := fc.FontLocation(line.Line[0].Face.Font).File; got != key {
		t.Fatalf("custom face lost priority: %s != %s", got, key)
	}
}
