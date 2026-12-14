import AppKit
import PDFKit
let a=CommandLine.arguments
let doc=PDFDocument(url:URL(fileURLWithPath:a[1]))!
let page=doc.page(at:0)!
let bounds=page.bounds(for:.mediaBox)
let image=NSImage(size:NSSize(width:bounds.width*3,height:bounds.height*3))
image.lockFocus()
NSColor.white.setFill();NSRect(origin:.zero,size:image.size).fill()
let ctx=NSGraphicsContext.current!.cgContext
ctx.scaleBy(x:3,y:3)
page.draw(with:.mediaBox,to:ctx)
image.unlockFocus()
let rep=NSBitmapImageRep(data:image.tiffRepresentation!)!
try! rep.representation(using:.png,properties:[:])!.write(to:URL(fileURLWithPath:a[2]))
