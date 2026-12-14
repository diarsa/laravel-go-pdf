package htmlrender

import (
	"bytes"
	"errors"
	"fmt"
	"io"
	"log"

	pr "github.com/benoitkugler/webrender/css/properties"
	"github.com/benoitkugler/webrender/css/validation"
	"github.com/benoitkugler/webrender/text"
	"github.com/benoitkugler/webrender/utils"
	"github.com/go-text/typesetting/fontscan"
	"golang.org/x/image/font/gofont/gobold"
	"golang.org/x/image/font/gofont/gobolditalic"
	"golang.org/x/image/font/gofont/goitalic"
	"golang.org/x/image/font/gofont/gomono"
	"golang.org/x/image/font/gofont/gomonobold"
	"golang.org/x/image/font/gofont/gomonobolditalic"
	"golang.org/x/image/font/gofont/gomonoitalic"
	"golang.org/x/image/font/gofont/goregular"
)

func bundledFonts() (*text.FontConfigurationGotext, error) {
	fc := text.NewFontConfigurationGotext(fontscan.NewFontMap(log.New(io.Discard, "", 0)))
	fc.FamilyFallbacks = map[string]string{"courier new": "Go Mono", "courier": "Go Mono", "monospace": "Go Mono", "sans-serif": "Go"}
	faces := []struct {
		family, style string
		weight        int
		data          []byte
	}{
		{"Go", "normal", 400, goregular.TTF}, {"Go", "normal", 700, gobold.TTF},
		{"Go", "italic", 400, goitalic.TTF}, {"Go", "italic", 700, gobolditalic.TTF},
		{"Go Mono", "normal", 400, gomono.TTF}, {"Go Mono", "normal", 700, gomonobold.TTF},
		{"Go Mono", "italic", 400, gomonoitalic.TTF}, {"Go Mono", "italic", 700, gomonobolditalic.TTF},
	}
	for i, face := range faces {
		desc := validation.FontFaceDescriptors{Src: []pr.TaggedString{{Tag: pr.External, S: fmt.Sprintf("bundle:%d", i)}}, FontFamily: pr.String(face.family), FontStyle: pr.String(face.style), FontWeight: pr.IntString{Int: face.weight}}
		if fc.AddFontFace(desc, func(string) (utils.RemoteRessource, error) {
			return utils.RemoteRessource{Content: bytes.NewReader(face.data)}, nil
		}) == "" {
			return nil, errors.New("font initialization failed")
		}
	}
	return fc, nil
}
