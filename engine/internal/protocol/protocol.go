// Package protocol defines the versioned, bounded NDJSON wire format.
package protocol

import (
	"bufio"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math"
)

const Version = 1
const EngineVersion = "0.1.0-alpha.1"

type Limits struct {
	InputBytes  int64 `json:"input_bytes"`
	OutputBytes int64 `json:"output_bytes"`
	Pages       int   `json:"pages"`
	LineBytes   int   `json:"line_bytes"`
	AssetBytes  int64 `json:"asset_bytes"`
	ImagePixels int64 `json:"image_pixels"`
}

func DefaultLimits() Limits { return Limits{512 << 20, 512 << 20, 5000, 1 << 20, 8 << 20, 16_000_000} }
func (l Limits) Validate() error {
	if l.InputBytes < 1 || l.OutputBytes < 1 || l.Pages < 1 || l.Pages > 100000 || l.LineBytes < 64 || l.LineBytes > 16<<20 || l.AssetBytes < 1 || l.ImagePixels < 1 {
		return errors.New("invalid resource limits")
	}
	return nil
}

type Config struct {
	Protocol     int       `json:"protocol"`
	Mode         string    `json:"mode"`
	Paper        string    `json:"paper"`
	Orientation  string    `json:"orientation"`
	Width        float64   `json:"width"`
	Height       float64   `json:"height"`
	Margins      []float64 `json:"margins"`
	Header       string    `json:"header"`
	Footer       string    `json:"footer"`
	PageNumber   bool      `json:"page_number"`
	Compression  bool      `json:"compression"`
	AllowedPaths []string  `json:"allowed_paths"`
	BaseURL      string    `json:"base_url"`
	Font         string    `json:"font"`
	FitHalfPage  bool      `json:"fit_half_page"`
	Limits       Limits    `json:"limits"`
}

func (c Config) Dimensions() (float64, float64, error) {
	w, h := 595.28, 841.89
	switch c.Paper {
	case "", "a4":
	case "a3":
		w, h = 841.89, 1190.55
	case "a5":
		w, h = 419.53, 595.28
	case "letter":
		w, h = 612, 792
	case "legal":
		w, h = 612, 1008
	case "custom":
		w, h = c.Width, c.Height
	default:
		return 0, 0, errors.New("unsupported paper")
	}
	if c.Orientation == "landscape" {
		w, h = h, w
	} else if c.Orientation != "" && c.Orientation != "portrait" {
		return 0, 0, errors.New("invalid orientation")
	}
	if math.IsNaN(w) || math.IsNaN(h) || math.IsInf(w, 0) || math.IsInf(h, 0) || w < 72 || h < 72 || w > 14400 || h > 14400 {
		return 0, 0, errors.New("invalid dimensions")
	}
	return w, h, nil
}

type Event struct {
	Type    string   `json:"type"`
	Text    string   `json:"text"`
	Columns []string `json:"columns"`
	Cells   []string `json:"cells"`
	Size    float64  `json:"size"`
	X       float64  `json:"x"`
	Y       float64  `json:"y"`
	Width   float64  `json:"width"`
	Height  float64  `json:"height"`
	Source  string   `json:"source"`
	Repeat  bool     `json:"repeat"`
}
type Reader struct {
	s     *bufio.Scanner
	n     int64
	limit int64
}

func NewReader(r io.Reader, l Limits) *Reader {
	s := bufio.NewScanner(io.LimitReader(r, l.InputBytes+1))
	s.Buffer(make([]byte, 4096), l.LineBytes)
	return &Reader{s: s, limit: l.InputBytes}
}
func (r *Reader) Next(v any) error {
	if !r.s.Scan() {
		if err := r.s.Err(); err != nil {
			return errors.New("input line exceeds limit or input read failed")
		}
		return io.EOF
	}
	r.n += int64(len(r.s.Bytes()) + 1)
	if r.n > r.limit {
		return errors.New("input size limit exceeded")
	}
	d := json.NewDecoder(newBytesReader(r.s.Bytes()))
	d.DisallowUnknownFields()
	if err := d.Decode(v); err != nil {
		return errors.New("invalid protocol record")
	}
	if d.Decode(new(any)) != io.EOF {
		return errors.New("trailing JSON data")
	}
	return nil
}

// tiny reader avoids a copy of each row.
type byteReader struct{ b []byte }

func newBytesReader(b []byte) *byteReader { return &byteReader{b} }
func (r *byteReader) Read(p []byte) (int, error) {
	if len(r.b) == 0 {
		return 0, io.EOF
	}
	n := copy(p, r.b)
	r.b = r.b[n:]
	return n, nil
}
func DecodeConfig(r io.Reader) (Config, error) {
	var c Config
	d := json.NewDecoder(io.LimitReader(r, 65537))
	d.DisallowUnknownFields()
	if err := d.Decode(&c); err != nil {
		return c, errors.New("invalid config")
	}
	if d.Decode(new(any)) != io.EOF {
		return c, errors.New("trailing config data")
	}
	if c.Protocol != Version {
		return c, fmt.Errorf("protocol mismatch: expected %d", Version)
	}
	if c.Mode != "native" && c.Mode != "table" && c.Mode != "html" {
		return c, errors.New("unsupported mode")
	}
	if c.FitHalfPage && c.Mode != "html" {
		return c, errors.New("fit_half_page requires HTML mode")
	}
	return c, c.Limits.Validate()
}
