package security

import (
	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
	"os"
	"path/filepath"
	"testing"
)

func TestAssetPolicy(t *testing.T) {
	root := t.TempDir()
	outside := t.TempDir()
	os.WriteFile(filepath.Join(root, "ok.txt"), []byte("ok"), 0600)
	os.WriteFile(filepath.Join(outside, "secret"), []byte("secret"), 0600)
	os.Symlink(filepath.Join(outside, "secret"), filepath.Join(root, "link"))
	a := Assets{Roots: []string{root}, Limits: protocol.DefaultLimits()}
	if b, e := a.Read(filepath.Join(root, "ok.txt")); e != nil || string(b) != "ok" {
		t.Fatal(e)
	}
	for _, p := range []string{filepath.Join(root, "link"), filepath.Join(outside, "secret"), "https://example.com/a.png", "http://169.254.169.254/latest/meta-data/", "file://host/etc/passwd", "data:text/plain;base64,!!!"} {
		if _, e := a.Read(p); e == nil {
			t.Errorf("allowed %s", p)
		}
	}
	a.Limits.AssetBytes = 1
	if _, e := a.Read(filepath.Join(root, "ok.txt")); e == nil {
		t.Fatal("limit ignored")
	}
}
