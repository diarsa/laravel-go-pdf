// Package security never delegates resource loading to a default network fetcher.
package security

import (
	"bytes"
	"encoding/base64"
	"errors"
	"image"
	_ "image/jpeg"
	_ "image/png"
	"io"
	"net/url"
	"os"
	"path/filepath"
	"strings"

	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
)

type Assets struct {
	Roots  []string
	Limits protocol.Limits
	used   int64
}

func (a *Assets) Read(source string) ([]byte, error) {
	var b []byte
	var err error
	if strings.HasPrefix(source, "data:") {
		parts := strings.SplitN(source, ",", 2)
		if len(parts) != 2 || !strings.HasSuffix(parts[0], ";base64") || int64(len(parts[1])) > a.Limits.AssetBytes*2 {
			return nil, errors.New("invalid or oversized data asset")
		}
		b, err = base64.StdEncoding.DecodeString(parts[1])
	} else {
		u, e := url.Parse(source)
		if e != nil {
			return nil, errors.New("invalid asset URL")
		}
		if u.Scheme != "" && u.Scheme != "file" || u.Host != "" || u.RawQuery != "" {
			return nil, errors.New("remote assets are disabled")
		}
		path := source
		if u.Scheme == "file" {
			path = u.Path
		}
		path, err = filepath.Abs(path)
		if err != nil {
			return nil, errors.New("invalid asset path")
		}
		allowed := false
		for _, root := range a.Roots {
			root, e = filepath.Abs(root)
			if e != nil {
				continue
			}
			canonical, e := filepath.EvalSymlinks(root)
			if e != nil {
				continue
			}
			rel, e := filepath.Rel(root, path)
			if e == nil && rel != ".." && !strings.HasPrefix(rel, ".."+string(filepath.Separator)) && !filepath.IsAbs(rel) {
				// Trust the configured root and its system ancestors, but no link below it.
				for p := path; p != root; p = filepath.Dir(p) {
					st, err := os.Lstat(p)
					if err != nil {
						return nil, errors.New("asset not available")
					}
					if st.Mode()&os.ModeSymlink != 0 {
						return nil, errors.New("symlink assets are forbidden")
					}
				}
				path = filepath.Join(canonical, rel)
				allowed = true
				break
			}
		}
		if !allowed {
			return nil, errors.New("asset outside allowed paths")
		}
		f, e := os.Open(path)
		if e != nil {
			return nil, errors.New("asset not available")
		}
		defer f.Close()
		st, e := f.Stat()
		if e != nil || !st.Mode().IsRegular() {
			return nil, errors.New("asset must be a regular file")
		}
		b, err = io.ReadAll(io.LimitReader(f, a.Limits.AssetBytes+1))
	}
	if err != nil {
		return nil, errors.New("asset read failed")
	}
	if int64(len(b)) > a.Limits.AssetBytes {
		return nil, errors.New("asset size limit exceeded")
	}
	a.used += int64(len(b))
	if a.used > a.Limits.InputBytes {
		return nil, errors.New("total asset budget exceeded")
	}
	// Check raster dimensions BEFORE the rendering engine can decode pixels.
	if cfg, _, e := image.DecodeConfig(bytes.NewReader(b)); e == nil {
		if cfg.Width <= 0 || cfg.Height <= 0 || int64(cfg.Width) > a.Limits.ImagePixels/int64(cfg.Height) {
			return nil, errors.New("image pixel limit exceeded")
		}
	}
	return b, nil
}
