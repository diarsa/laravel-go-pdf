//go:build !native_only

package main

import (
	"context"
	"github.com/diarsa/laravel-go-pdf/engine/internal/htmlrender"
	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
	"io"
)

var supportedModes = []string{"html", "native", "table"}

func renderHTML(ctx context.Context, in io.Reader, out io.Writer, c protocol.Config) (int, error) {
	return htmlrender.Render(ctx, in, out, c)
}
