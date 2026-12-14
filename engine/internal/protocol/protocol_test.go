package protocol

import (
	"strings"
	"testing"
)

func TestReaderRejectsMalformed(t *testing.T) {
	for _, s := range []string{"{} {}\n", "{\"unknown\":1}\n", strings.Repeat("x", 200) + "\n"} {
		l := DefaultLimits()
		l.LineBytes = 128
		r := NewReader(strings.NewReader(s), l)
		if e := r.Next(new(Event)); e == nil {
			t.Fatal("accepted malformed record")
		}
	}
}
func FuzzProtocol(f *testing.F) {
	f.Add("{\"type\":\"end\"}\n")
	f.Fuzz(func(t *testing.T, s string) {
		l := DefaultLimits()
		l.InputBytes = 4096
		l.LineBytes = 1024
		_ = NewReader(strings.NewReader(s), l).Next(new(Event))
	})
}
