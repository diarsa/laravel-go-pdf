package native

import (
	"bytes"
	"context"
	"errors"
	"io"
	"strconv"
	"strings"
	"testing"
)

// Check raw cross-reference offsets independently of the writer implementation.
func TestCrossReferenceIntegrity(t *testing.T) {
	var out bytes.Buffer
	c := testConfig()
	c.Compression = true
	if _, err := Render(context.Background(), strings.NewReader("{\"type\":\"text\",\"text\":\"Invoice 123\"}\n{\"type\":\"end\"}\n"), &out, c); err != nil {
		t.Fatal(err)
	}
	b := out.Bytes()
	marker := bytes.LastIndex(b, []byte("startxref\n"))
	if marker < 0 {
		t.Fatal("missing startxref")
	}
	start, _ := strconv.Atoi(strings.Split(string(b[marker+10:]), "\n")[0])
	if start < 0 || start >= len(b) || !bytes.HasPrefix(b[start:], []byte("xref\n")) {
		t.Fatal("incorrect startxref offset")
	}
	lines := strings.Split(string(b[start:]), "\n")
	parts := strings.Fields(lines[1])
	count, err := strconv.Atoi(parts[1])
	if err != nil || count < 3 {
		t.Fatal("bad xref count")
	}
	for id := 1; id < count; id++ {
		entry := strings.Fields(lines[id+2])
		offset, err := strconv.Atoi(entry[0])
		if err != nil || offset <= 0 || offset >= len(b) {
			t.Fatal("invalid object offset")
		}
		want := strconv.Itoa(id) + " 0 obj\n"
		if !bytes.HasPrefix(b[offset:], []byte(want)) {
			t.Fatalf("xref object %d points to wrong object", id)
		}
	}
}

type failingWriter struct{}

func (failingWriter) Write([]byte) (int, error) { return 0, io.ErrClosedPipe }
func TestWriterPropagatesIOErrors(t *testing.T) {
	p := NewWriter(failingWriter{}, 1<<20, true)
	p.Page(595, 842, []byte(""), "")
	if err := p.Close(); !errors.Is(err, io.ErrClosedPipe) {
		t.Fatalf("I/O error lost: %v", err)
	}
}
