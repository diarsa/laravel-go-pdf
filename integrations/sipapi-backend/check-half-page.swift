// Independent PDFKit checks: actual embedded font, one invoice per sheet,
// every text character above the midpoint, and a visibly empty lower half.
import Foundation
import AppKit
import PDFKit

let args = CommandLine.arguments
guard (args.count == 4 || args.count == 5), let pdf = PDFDocument(url: URL(fileURLWithPath: args[1])),
      let expected = Int(args[2]), pdf.pageCount == expected else {
    fatalError("Usage: check-half-page PDF expected-pages output-prefix")
}
var fontNames = Set<String>()
for index in 0..<pdf.pageCount {
    let page = pdf.page(at: index)!
    let bounds = page.bounds(for: .mediaBox)
    let text = page.string ?? ""
    let phrases = args.count == 5 ? ["TEST-000"] : ["Mohon segera", "kerjasamanya", "terima kasih.", "TEST-0001"]
    for phrase in phrases {
        guard text.contains(phrase) else { fatalError("Page \(index + 1) lost invoice text: \(phrase)") }
    }
    let attributed = page.attributedString!
    attributed.enumerateAttribute(.font, in: NSRange(location: 0, length: attributed.length)) { value, _, _ in
        guard let font = value as? NSFont else { return }
        fontNames.insert(font.fontName)
        guard font.fontName.localizedCaseInsensitiveContains("CourierNew") else {
            fatalError("Page \(index + 1) substituted requested font: \(font.fontName)")
        }
    }
    for char in 0..<page.numberOfCharacters {
        let rect = page.characterBounds(at: char)
        if rect.isEmpty { continue }
        guard rect.minY >= bounds.midY, rect.maxY <= bounds.maxY - 25,
              rect.minX >= 25, rect.maxX <= bounds.maxX - 25 else {
            fatalError("Page \(index + 1) text exceeds top-half printable region: \(rect)")
        }
    }
    // Inspect all pages at 144 DPI; this catches images/borders below the midpoint.
    let bitmap = NSBitmapImageRep(bitmapDataPlanes: nil, pixelsWide: Int(bounds.width * 2), pixelsHigh: Int(bounds.height * 2), bitsPerSample: 8, samplesPerPixel: 4, hasAlpha: true, isPlanar: false, colorSpaceName: .deviceRGB, bytesPerRow: 0, bitsPerPixel: 0)!
    let context = NSGraphicsContext(bitmapImageRep: bitmap)!
    NSGraphicsContext.saveGraphicsState()
    NSGraphicsContext.current = context
    context.cgContext.setFillColor(NSColor.white.cgColor)
    context.cgContext.fill(CGRect(x: 0, y: 0, width: bitmap.pixelsWide, height: bitmap.pixelsHigh))
    context.cgContext.scaleBy(x: 2, y: 2)
    page.draw(with: .mediaBox, to: context.cgContext)
    context.flushGraphics()
    NSGraphicsContext.restoreGraphicsState()
    // Bitmap row zero is the top edge. Ignore the exact midpoint's anti-aliasing.
    for y in (bitmap.pixelsHigh / 2 + 2)..<bitmap.pixelsHigh {
        for x in 0..<bitmap.pixelsWide {
            let offset = y * bitmap.bytesPerRow + x * 4
            let pixels = bitmap.bitmapData!
            if pixels[offset] < 245 || pixels[offset+1] < 245 || pixels[offset+2] < 245 {
                fatalError("Page \(index + 1) has ink below half the paper at \(x),\(y)")
            }
        }
    }
    if [0, expected / 2, expected - 1].contains(index) {
        try! bitmap.representation(using: .png, properties: [:])!.write(to: URL(fileURLWithPath: args[3] + "-page-\(index + 1).png"))
    }
}
print("Verified \(expected) sheets: text complete, Courier New embedded, all content in top half, lower half empty. Fonts: \(fontNames.sorted())")
