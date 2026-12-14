import Foundation
import PDFKit
let a=CommandLine.arguments
guard a.count >= 3, let doc=PDFDocument(url:URL(fileURLWithPath:a[1])),let text=doc.string else {fputs("Unreadable PDF text\n",stderr);exit(1)}
for s in a.dropFirst(2){if !text.contains(s){fputs("Missing expected extracted text\n",stderr);exit(1)}}
print("Verified expected HTML text in \(doc.pageCount) pages")
