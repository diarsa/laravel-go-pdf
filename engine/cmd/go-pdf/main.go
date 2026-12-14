package main

import (
	"bufio"
	"context"
	"encoding/json"
	"errors"
	"flag"
	"io"
	"os"
	"os/signal"
	"path/filepath"
	"syscall"
	"time"

	"github.com/diarsa/laravel-go-pdf/engine/internal/native"
	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
)

func main() {
	if e := run(); e != nil {
		_ = json.NewEncoder(os.Stderr).Encode(map[string]any{"error": map[string]string{"code": "RENDER_FAILED", "message": safeMessage(e)}})
		os.Exit(1)
	}
}
func safeMessage(e error) string {
	if e == context.DeadlineExceeded {
		return "render deadline exceeded"
	}
	if e == context.Canceled {
		return "render cancelled"
	}
	var pe *os.PathError
	if errors.As(e, &pe) {
		return "filesystem operation failed"
	}
	return e.Error()
}
func run() error {
	fs := flag.NewFlagSet("go-pdf", flag.ContinueOnError)
	fs.SetOutput(io.Discard)
	version := fs.Bool("version", false, "Print engine metadata")
	config := fs.String("config", "", "Config JSON file")
	input := fs.String("input", "-", "NDJSON or HTML file; - means stdin")
	output := fs.String("output", "", "New output PDF file")
	timeout := fs.Duration("timeout", 120*time.Second, "Rendering deadline")
	if e := fs.Parse(os.Args[1:]); e != nil {
		return errors.New("invalid CLI arguments")
	}
	if fs.NArg() != 0 {
		return errors.New("unexpected CLI arguments")
	}
	if *version {
		return json.NewEncoder(os.Stdout).Encode(map[string]any{"version": protocol.EngineVersion, "protocol": protocol.Version, "modes": supportedModes})
	}
	if *config == "" || *output == "" || *timeout <= 0 {
		return errors.New("--config, --output and a positive --timeout are required")
	}
	cf, e := os.Open(*config)
	if e != nil {
		return e
	}
	c, e := protocol.DecodeConfig(cf)
	_ = cf.Close()
	if e != nil {
		return e
	}
	var in io.Reader = os.Stdin
	if *input != "-" {
		f, e := os.Open(*input)
		if e != nil {
			return e
		}
		defer f.Close()
		st, e := f.Stat()
		if e != nil || !st.Mode().IsRegular() {
			return errors.New("input must be a regular file")
		}
		in = f
	}
	if _, e = os.Lstat(*output); !os.IsNotExist(e) {
		return errors.New("output must not already exist")
	}
	f, e := os.CreateTemp(filepath.Dir(*output), ".go-pdf-*.part")
	if e != nil {
		return e
	}
	temp := f.Name()
	defer os.Remove(temp)
	defer f.Close()
	if e = f.Chmod(0600); e != nil {
		return e
	}
	writer := bufio.NewWriterSize(f, 64<<10)
	sigctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	ctx, cancel := context.WithTimeout(sigctx, *timeout)
	defer cancel()
	type result struct {
		pages int
		err   error
	}
	done := make(chan result, 1)
	go func() {
		defer func() {
			if recover() != nil {
				done <- result{0, errors.New("renderer rejected input due to an internal error")}
			}
		}()
		var pages int
		var e error
		if c.Mode == "html" {
			pages, e = renderHTML(ctx, in, writer, c)
		} else {
			pages, e = native.Render(ctx, in, writer, c)
		}
		done <- result{pages, e}
	}()
	var pages int
	select {
	case r := <-done:
		if r.err != nil {
			return r.err
		}
		pages = r.pages
	case <-ctx.Done():
		return ctx.Err()
	}
	if e = writer.Flush(); e != nil {
		return e
	}
	if e = f.Sync(); e != nil {
		return e
	}
	if e = f.Close(); e != nil {
		return e
	}
	if e = os.Rename(temp, *output); e != nil {
		return e
	}
	return json.NewEncoder(os.Stdout).Encode(map[string]any{"protocol": protocol.Version, "pages": pages})
}
