package native

import (
	"bytes"
	"crypto/sha256"
	"errors"
	"fmt"
	"image"
	"image/color"
	"image/draw"
	"strings"

	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
)

func (r *Renderer) image(e protocol.Event) error {
	data, err := r.assets.Read(e.Source)
	if err != nil {
		return err
	}
	cfg, format, err := image.DecodeConfig(bytes.NewReader(data))
	if err != nil || (format != "jpeg" && format != "png") {
		return errors.New("native images support PNG and JPEG only")
	}
	width := e.Width
	if width <= 0 {
		width = min(float64(cfg.Width), r.available())
	}
	height := e.Height
	if height <= 0 {
		height = width * float64(cfg.Height) / float64(cfg.Width)
	}
	if width > r.available() || height > r.bottom()-r.margins[0] {
		return errors.New("image exceeds page content area")
	}
	if r.y+height > r.bottom() {
		if err = r.newPage(); err != nil {
			return err
		}
	}
	hash := sha256.Sum256(data)
	id, exists := r.images[hash]
	if !exists {
		if format == "jpeg" {
			if cfg.ColorModel != color.YCbCrModel && cfg.ColorModel != color.GrayModel {
				return errors.New("unsupported JPEG color model")
			}
			space := "/DeviceRGB"
			if cfg.ColorModel == color.GrayModel {
				space = "/DeviceGray"
			}
			id = r.pdf.Stream(fmt.Sprintf("/Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace %s /BitsPerComponent 8 /Filter /DCTDecode", cfg.Width, cfg.Height, space), data, false)
		} else {
			img, _, err := image.Decode(bytes.NewReader(data))
			if err != nil {
				return errors.New("invalid image")
			}
			// Flatten transparency against white. Allocate at most the checked pixel budget.
			rgba := image.NewRGBA(image.Rect(0, 0, cfg.Width, cfg.Height))
			draw.Draw(rgba, rgba.Bounds(), image.White, image.Point{}, draw.Src)
			draw.Draw(rgba, rgba.Bounds(), img, img.Bounds().Min, draw.Over)
			rgb := make([]byte, 0, cfg.Width*cfg.Height*3)
			for y := 0; y < cfg.Height; y++ {
				for x := 0; x < cfg.Width; x++ {
					i := rgba.PixOffset(x, y)
					rgb = append(rgb, rgba.Pix[i:i+3]...)
				}
			}
			id = r.pdf.Stream(fmt.Sprintf("/Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8", cfg.Width, cfg.Height), rgb, true)
		}
		r.images[hash] = id
	}
	r.pageImages[id] = true
	var b strings.Builder
	fmt.Fprintf(&b, "q %.3f 0 0 %.3f %.3f %.3f cm /I%d Do Q\n", width, height, r.margins[3], r.h-r.y-height, id)
	r.content.WriteString(b.String())
	r.y += height + 6
	return r.pdf.err
}
