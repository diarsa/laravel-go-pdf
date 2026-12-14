// Development-only independent QR decoding of a rasterized PDF page.
package main

import (
 "fmt"
 "image/png"
 "os"
 "github.com/makiuchi-d/gozxing"
 "github.com/makiuchi-d/gozxing/qrcode"
)
func main(){if len(os.Args)!=3{panic("usage: qrcheck PNG EXPECTED_URL")};f,e:=os.Open(os.Args[1]);if e!=nil{panic(e)};defer f.Close();img,e:=png.Decode(f);if e!=nil{panic(e)};bitmap,e:=gozxing.NewBinaryBitmapFromImage(img);if e!=nil{panic(e)};result,e:=qrcode.NewQRCodeReader().Decode(bitmap,map[gozxing.DecodeHintType]interface{}{gozxing.DecodeHintType_TRY_HARDER:true});if e!=nil{panic(e)};if result.GetText()!=os.Args[2]{panic("QR payload mismatch")};fmt.Println("Rendered QR payload independently verified")}
