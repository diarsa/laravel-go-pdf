// Isolated development benchmark adapters. Neither is a production dependency.
package main

import (
	"flag"
	"fmt"
	"os"

	"github.com/go-pdf/fpdf"
	"github.com/signintech/gopdf"
	"golang.org/x/image/font/gofont/goregular"
)

func main() {
	engine := flag.String("engine", "fpdf", "fpdf or gopdf")
	pages := flag.Int("pages", 1, "pages")
	output := flag.String("output", "candidate.pdf", "output")
	flag.Parse()
	var err error
	if *engine == "fpdf" {
		err = fpdfRun(*pages, *output)
	} else if *engine == "gopdf" {
		err = gopdfRun(*pages, *output)
	} else {
		err = fmt.Errorf("invalid engine")
	}
	if err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}
func fpdfRun(pages int, output string) error {
	p := fpdf.New("P", "pt", "A4", "")
	p.SetMargins(40, 40, 40)
	p.SetAutoPageBreak(false, 40)
	p.AddUTF8FontFromBytes("Go", "", goregular.TTF)
	width := (595.28 - 80) / 3
	for page := 0; page < pages; page++ {
		p.AddPage()
		p.SetFont("Go", "", 10)
		p.Text(40, 32, "Transaction report")
		p.SetFont("Go", "", 9)
		p.Text(40, 829.89, fmt.Sprintf("Confidential | Page %d", page+1))
		for row := -1; row < 30; row++ {
			cells := []string{"Record ID", "Description", "Amount"}
			if row >= 0 {
				cells = []string{fmt.Sprintf("R%08d", page*30+row), "Service payment", "125.00"}
			}
			y := 40 + float64(row+1)*22
			for col, cell := range cells {
				x := 40 + float64(col)*width
				if row == -1 {
					p.SetFillColor(235, 235, 235)
					p.Rect(x, y, width, 22, "F")
				}
				p.SetLineWidth(.5)
				p.Rect(x, y, width, 22, "D")
				p.SetFont("Go", "", 10)
				p.Text(x+4, y+14, cell)
			}
		}
	}
	return p.OutputFileAndClose(output)
}
func gopdfRun(pages int, output string) error {
	p := &gopdf.GoPdf{}
	p.Start(gopdf.Config{PageSize: gopdf.Rect{W: 595.28, H: 841.89}})
	if e := p.AddTTFFontData("Go", goregular.TTF); e != nil {
		return e
	}
	width := (595.28 - 80) / 3
	for page := 0; page < pages; page++ {
		p.AddPage()
		if e := p.SetFont("Go", "", 10); e != nil {
			return e
		}
		p.SetXY(40, 22)
		if e := p.Text("Transaction report"); e != nil {
			return e
		}
		p.SetXY(40, 820)
		if e := p.Text(fmt.Sprintf("Confidential | Page %d", page+1)); e != nil {
			return e
		}
		for row := -1; row < 30; row++ {
			cells := []string{"Record ID", "Description", "Amount"}
			if row >= 0 {
				cells = []string{fmt.Sprintf("R%08d", page*30+row), "Service payment", "125.00"}
			}
			y := 40 + float64(row+1)*22
			for col, cell := range cells {
				x := 40 + float64(col)*width
				p.SetLineWidth(.5)
				p.RectFromUpperLeft(x, y, width, 22)
				p.SetXY(x+4, y+14)
				if e := p.Text(cell); e != nil {
					return e
				}
			}
		}
	}
	return p.WritePdf(output)
}
