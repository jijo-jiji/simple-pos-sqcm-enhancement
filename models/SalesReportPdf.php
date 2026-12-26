<?php

/**
 * C3: creates the sales report as an A4 PDF file, with no extra library.
 *
 * It uses Helvetica, which every PDF viewer has built in. That font covers
 * Western European letters only; any other character is printed as "?".
 */
class SalesReportPdf
{
    private const PAGE_WIDTH = 595;
    private const PAGE_HEIGHT = 842;
    private const MARGIN = 40;
    private const BOTTOM = 60;
    private const ROW_HEIGHT = 18;

    // Column: [title, key in the report row, x position, width, right aligned]
    private const COLUMNS = [
        ['Date', 'created_at', 40, 90, false],
        ['Product', 'product_name', 134, 156, false],
        ['Category', 'category_name', 294, 91, false],
        ['Qty', 'quantity', 389, 34, true],
        ['Price', 'price', 427, 58, true],
        ['Subtotal', 'subtotal', 489, 66, true],
    ];

    // Helvetica letter widths for characters 32 to 126, in 1/1000 of the font size
    private const WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    private $pages = [];
    private $y = 0;

    /**
     * @param array $report The result of Sales::getReport()
     * @return string The PDF file content
     */
    public static function create(array $report, string $filterText, string $printedAt): string
    {
        $pdf = new SalesReportPdf();
        $pdf->addHeader($filterText, $printedAt);
        $pdf->addTableHeading();

        foreach ($report['rows'] as $row) {
            $pdf->startPageIfFull();
            $pdf->addRow($row);
        }

        $pdf->startPageIfFull();
        $pdf->addTotal($report);
        $pdf->addPageNumbers();

        return $pdf->build();
    }

    private function addHeader(string $filterText, string $printedAt): void
    {
        $this->addPage();
        $this->text(self::MARGIN, SHOP_NAME, 18, true);
        $this->y -= 22;
        $this->text(self::MARGIN, 'Sales Report', 13, true);
        $this->y -= 20;

        foreach ($this->wrap('Filter: '.$filterText, self::PAGE_WIDTH - 2 * self::MARGIN, 10) as $line) {
            $this->text(self::MARGIN, $line, 10);
            $this->y -= 14;
        }

        $this->text(self::MARGIN, 'Printed: '.$printedAt, 10);
        $this->y -= 26;
    }

    private function addTableHeading(): void
    {
        $this->shade();
        foreach (self::COLUMNS as [$title, , $x, $width, $right]) {
            $this->cell($title, $x, $width, $right);
        }
        $this->y -= self::ROW_HEIGHT;
    }

    private function addRow(array $row): void
    {
        $row['created_at'] = substr($row['created_at'], 0, 16);
        $row['price'] = number_format((float) $row['price'], 2);
        $row['subtotal'] = number_format((float) $row['subtotal'], 2);

        foreach (self::COLUMNS as [, $key, $x, $width, $right]) {
            $this->cell((string) $row[$key], $x, $width, $right);
        }
        $this->y -= self::ROW_HEIGHT;
    }

    private function addTotal(array $report): void
    {
        $this->shade();
        $this->cell('Total ('.count($report['rows']).' rows)', self::MARGIN, 250, false, true);
        $this->cell(number_format((float) $report['total'], 2).' PHP', 389, 166, true, true);
    }

    private function addPageNumbers(): void
    {
        $count = count($this->pages);
        $this->y = self::MARGIN - 8;

        foreach (array_keys($this->pages) as $index) {
            $label = 'Page '.($index + 1).' of '.$count;
            $x = self::PAGE_WIDTH - self::MARGIN - $this->width($label, 9);
            $this->text($x, $label, 9, false, $index);
        }
    }

    private function addPage(): void
    {
        $this->pages[] = '';
        $this->y = self::PAGE_HEIGHT - self::MARGIN - 14;
    }

    private function startPageIfFull(): void
    {
        if ($this->y >= self::BOTTOM) return;

        $this->addPage();
        $this->addTableHeading();
    }

    private function cell(string $text, int $x, int $width, bool $right, bool $bold = false): void
    {
        $text = $this->shorten($text, $width, 9);
        if ($right) $x += $width - $this->width($text, 9);

        $this->text($x, $text, 9, $bold);
    }

    private function shade(): void
    {
        $this->pages[count($this->pages) - 1] .= sprintf(
            "0.89 0.91 0.94 rg %d %.2F %d %d re f 0 g\n",
            self::MARGIN - 4,
            $this->y - 5,
            self::PAGE_WIDTH - 2 * self::MARGIN + 8,
            self::ROW_HEIGHT
        );
    }

    private function text(float $x, string $text, int $size, bool $bold = false, ?int $page = null): void
    {
        $this->pages[$page ?? count($this->pages) - 1] .= sprintf(
            "BT /%s %d Tf %.2F %.2F Td (%s) Tj ET\n",
            $bold ? 'F2' : 'F1',
            $size,
            $x,
            $this->y,
            // Brackets and backslashes have a special meaning inside PDF text
            addcslashes($this->encode($text), '\\()')
        );
    }

    private function encode(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F]+/', ' ', $text);

        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    private function width(string $text, int $size): float
    {
        $total = 0;
        foreach (str_split($this->encode($text)) as $letter) {
            // 667 is a safe estimate for accented letters
            $total += self::WIDTHS[ord($letter) - 32] ?? 667;
        }

        return $total * $size / 1000;
    }

    private function shorten(string $text, int $width, int $size): string
    {
        if ($this->width($text, $size) <= $width) return $text;

        while ($text !== '' && $this->width($text.'...', $size) > $width) {
            $text = mb_substr($text, 0, -1);
        }

        return $text.'...';
    }

    private function wrap(string $text, int $width, int $size): array
    {
        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $line = trim(end($lines).' '.$word);
            if ($this->width($line, $size) <= $width) {
                $lines[count($lines) - 1] = $line;
            } else {
                $lines[] = $this->shorten($word, $width, $size);
            }
        }

        return $lines;
    }

    /**
     * Put the pages together as a PDF 1.4 file: numbered objects, then a table
     * with the byte position of each object.
     */
    private function build(): string
    {
        $font = '<< /Type /Font /Subtype /Type1 /BaseFont /%s /Encoding /WinAnsiEncoding >>';
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => sprintf($font, 'Helvetica'),
            4 => sprintf($font, 'Helvetica-Bold'),
            5 => '<< /Title (Sales Report) >>',
        ];

        $kids = [];
        foreach ($this->pages as $index => $content) {
            $id = 6 + $index * 2;
            $kids[] = "$id 0 R";
            $objects[$id] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $id + 1
            );
            $objects[$id + 1] = '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $file = "%PDF-1.4\n";
        $table = "0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $table .= sprintf("%010d 00000 n \n", strlen($file));
            $file .= "$id 0 obj\n$object\nendobj\n";
        }

        $size = count($objects) + 1;
        $start = strlen($file);

        return $file."xref\n0 $size\n$table"."trailer\n<< /Size $size /Root 1 0 R /Info 5 0 R >>\nstartxref\n$start\n%%EOF\n";
    }
}
