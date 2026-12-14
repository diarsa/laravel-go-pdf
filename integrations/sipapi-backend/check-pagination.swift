// Independent PDFKit check of all pages, including every character's bounds.
import Foundation
import AppKit
import PDFKit
let a=CommandLine.arguments
let doc=PDFDocument(url:URL(fileURLWithPath:a[1]))!
let expected=Int(a[2])!
if doc.pageCount != expected {fatalError("Unexpected page count")}
for i in 0..<doc.pageCount {
 let page=doc.page(at:i)!
 guard let text=page.string else {fatalError("Missing PDF text")}
 for phrase in ["Mohon segera", "kerjasamanya", "terima kasih.", "TEST-0001"] {
  if !text.contains(phrase) {fatalError("Page \(i+1) lost expected invoice text: \(phrase)")}
 }
 let bounds=page.bounds(for:.mediaBox)
 for index in 0..<page.numberOfCharacters {
  let rect=page.characterBounds(at:index)
  if rect.isEmpty {continue}
  if rect.maxX > bounds.maxX-25 || rect.minX < bounds.minX+25 {
   fatalError("Page \(i+1) has text outside printable width: \(rect)")
  }
 }
}
for index in [0,expected/2,expected-1] {
 let page=doc.page(at:index)!
 let bounds=page.bounds(for:.mediaBox)
 let image=NSImage(size:bounds.size);image.lockFocus();NSColor.white.setFill();NSRect(origin:.zero,size:bounds.size).fill();page.draw(with:.mediaBox,to:NSGraphicsContext.current!.cgContext);image.unlockFocus()
 let rep=NSBitmapImageRep(data:image.tiffRepresentation!)!
 try! rep.representation(using:.png,properties:[:])!.write(to:URL(fileURLWithPath:a[3]+"-page-\(index+1).png"))
}
print("Verified \(expected) pages: invoice text complete and every character inside printable width")
