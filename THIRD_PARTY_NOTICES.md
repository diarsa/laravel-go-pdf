# Third-party notices

Laravel Go PDF is MIT licensed. Bundled engines statically link the pinned Go modules in engine/go.mod and Go's standard library. Complete upstream license texts are included under docs/licenses. PHP dependencies are delivered by Composer with their own licenses; see composer.lock and composer licenses.

| Dependency | Purpose | Upstream license |
|---|---|---|
| benoitkugler/go-weasyprint | HTML PDF backend | BSD-3-Clause |
| benoitkugler/webrender | CSS/HTML/SVG layout | BSD-3-Clause |
| benoitkugler/pdf | HTML PDF model/serialization | MIT |
| benoitkugler/textprocessing | Text layout support | License texts in docs/licenses; includes ported components with their own notices |
| benoitkugler/textlayout | Font/text support | License texts in docs/licenses; includes component notices |
| benoitkugler/pstokenizer | PDF/font parsing | MIT |
| go-text/typesetting | Pure-Go shaping/font handling | MIT/Unlicense; see upstream texts |
| skip2/go-qrcode | QR encoding | MIT |
| golang.org/x/image, x/net, x/text | Font parsing, HTML, text utilities | BSD-3-Clause and additional component notices |
| Go and Go Mono (regular, bold, italic, bold italic) | Embedded default fonts | Go font license in x/image/font/gofont/ttfs/README |

Development-only benchmark adapters use go-pdf/fpdf (MIT), signintech/gopdf (MIT) and their own transitive licenses. They are isolated in benchmarks/candidates and are not linked into production engines. Test-only modules are not linked into the engines. Verify all actual transitive licenses/advisories before release; this list is not a substitute for legal review.

**Material license distinction:** textprocessing's upstream root license is LGPL-2.1. The full HTML executable contains this dependency; the native-only executable does not. Original PHP/native package code remains MIT. Matching engine and vendored dependency source must accompany reviewed binary distribution artifacts; see docs/distribution.md. No claim of an exclusively MIT/BSD HTML binary is made.
