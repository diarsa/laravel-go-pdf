// macOS development-only independent PDF parser, text and raster validation.
import Foundation
import PDFKit
import AppKit
let args = CommandLine.arguments
if args.count < 3 { fatalError("usage: validate.swift PDF EXPECTED_PAGES [PNG]") }
guard let pdf = PDFDocument(url: URL(fileURLWithPath: args[1])), let expected = Int(args[2]), pdf.pageCount == expected else { fatalError("PDF parse/page count mismatch") }
var ids = Set<String>()
let regex = try! NSRegularExpression(pattern: "R[0-9]{8}")
var titleClearance = [Int: Bool]()
for selection in pdf.findString("Transaction report", withOptions: []) {
    for page in selection.pages {
        titleClearance[pdf.index(for: page)] = selection.bounds(for: page).minY > page.bounds(for: .mediaBox).height - 38
    }
}
for i in 0..<pdf.pageCount {
    guard let page = pdf.page(at: i), let text = page.string else { fatalError("unreadable page") }
    let matches = regex.matches(in: text, range: NSRange(text.startIndex..., in: text))
    if !matches.isEmpty {
        if matches.count != 30 { fatalError("expected 30 records on page \(i+1), got \(matches.count)") }
        if !text.contains("Record ID") || !text.contains("Transaction report") || !text.contains("Confidential") { fatalError("missing header/footer") }
        if titleClearance[i] != true {
            fatalError("report title overlaps table boundary")
        }
        for match in matches { let id = String(text[Range(match.range, in: text)!]); if !ids.insert(id).inserted { fatalError("duplicate record") } }
    }
}
if !ids.isEmpty {
    if ids.count != expected*30 {fatalError("record count mismatch")}
    for i in 0..<(expected*30) { if !ids.contains(String(format:"R%08d",i)) {fatalError("missing record")} }
}
if args.count > 3, let page = pdf.page(at: 0) {
    let box = page.bounds(for: .mediaBox)
    let image = NSImage(size: box.size)
    image.lockFocus(); NSColor.white.setFill(); NSRect(origin: .zero, size: box.size).fill()
    page.draw(with: .mediaBox, to: NSGraphicsContext.current!.cgContext)
    image.unlockFocus()
    let rep = NSBitmapImageRep(data: image.tiffRepresentation!)!
    try! rep.representation(using: .png, properties: [:])!.write(to: URL(fileURLWithPath: args[3]))
}
print("Validated \(pdf.pageCount) pages, \(ids.count) unique records")
