module github.com/diarsa/laravel-go-pdf/engine

go 1.27.4

replace github.com/benoitkugler/webrender => ./third_party/webrender

require (
	github.com/benoitkugler/go-weasyprint v0.0.16
	github.com/benoitkugler/pdf v0.0.16
	github.com/benoitkugler/webrender v0.0.15
	github.com/go-text/typesetting v0.3.6-0.20261001104650-7f66441ebcc8
	github.com/skip2/go-qrcode v0.0.0-20200617195104-da1b6568686e
	golang.org/x/image v0.49.0
	golang.org/x/net v0.65.0
)

require (
	github.com/benoitkugler/pstokenizer v1.0.1 // indirect
	github.com/benoitkugler/textlayout v0.3.2 // indirect
	github.com/benoitkugler/textprocessing v0.0.6 // indirect
	github.com/hhrutter/lzw v1.0.0 // indirect
	golang.org/x/text v0.45.0 // indirect
)
