# Migrating from DomPDF

Replace the facade import with `use GoPdf\Facades\Pdf;`. loadView/loadHtml, setPaper, save, download and stream have similar calling shapes, but this is not full DomPDF compatibility. Review docs/compatibility.md and render representative invoices before switching a production template.

Remove JavaScript, interactive embeds, browser assets and remote asset URLs. Copy fonts/images/stylesheets into allowlisted local directories and use file URLs or base64 embedded assets. Font families must exist in bundled or explicitly provided fonts. Unknown elements, upstream warnings and missing assets fail instead of silently losing document content. CSS print layout can differ between engines even for accepted declarations.

For long reports, replace a giant Blade foreach/table with Pdf::table()->columns(...)->rows($lazyRows). The table mode has equal columns, plain text cells and a fixed business style; complex nested markup is not carried across. Format money/dates in Laravel before yielding cells. Keep HTML mode for bounded, styled documents and use the native builder for predictable custom layouts. Do not call output() before Storage uploads or downloads.

Header/footer helpers accept text, not callback-driven HTML or PHP execution. No arbitrary DomPDF options, JavaScript, inline PHP, total-page aliases or browser fallback are accepted. Use the new API's explicit supported options. A rendered builder is immutable and retains its temporary file until released; create a fresh one per document.
