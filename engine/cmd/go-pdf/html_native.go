//go:build native_only

package main

import (
	"context"
	"errors"
	"github.com/diarsa/laravel-go-pdf/engine/internal/protocol"
	"io"
)

var supportedModes = []string{"native", "table"}

func renderHTML(_ context.Context, _ io.Reader, _ io.Writer, _ protocol.Config) (int, error) {
	return 0, errors.New("HTML requires the bundled HTML engine variant")
}
