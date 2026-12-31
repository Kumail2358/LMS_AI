<?php

namespace App\Support;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A table of text and figures that is shown on a page (fees._figures) and downloaded as Excel from the same rows. */
class FigureTable
{
    /**
     * A cell is text, a number, null for empty, or [value, url] for a link.
     *
     * @param string[] $head
     * @param array<int, array> $rows
     * @param array<int, array> $foot total lines
     */
    public function __construct(public readonly array $head, public readonly array $rows, public readonly array $foot = []) {}

    public function download(string $title): StreamedResponse
    {
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $lines = [[$title], $this->head, ...$this->rows, ...$this->foot];

        foreach ($lines as $line => $cells) {
            foreach (array_values($cells) as $column => $cell) {
                $value = is_array($cell) ? $cell[0] : $cell;
                // Text stays text, so no name can run as a formula.
                match (true) {
                    $value === null   => null,
                    is_string($value) => $sheet->setCellValueExplicit([$column + 1, $line + 1], $value, DataType::TYPE_STRING),
                    default           => $sheet->setCellValue([$column + 1, $line + 1], $value),
                };
            }
        }

        $last = $sheet->getHighestColumn();
        $sheet->getStyle("A1:{$last}2")->getFont()->setBold(true);
        if ($this->foot) {
            $sheet->getStyle('A' . (count($lines) - count($this->foot) + 1) . ":{$last}" . count($lines))->getFont()->setBold(true);
        }
        foreach (range(1, count($this->head)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth(16);
        }
        $sheet->freezePane('A3');

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), Str::slug($title) . '.xlsx');
    }
}
