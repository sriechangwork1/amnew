<?php

declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Builds one-sheet Excel files. Text is always written as text, so it can never run as a formula. */
final class SheetService
{
    /**
     * @param string[] $headers
     * @param array<int, array<int, mixed>> $rows
     */
    public static function build(string $title, array $headers, array $rows): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr($title, 0, 31));
        foreach ([$headers, ...$rows] as $i => $row) {
            foreach (array_values($row) as $c => $value) {
                $cell = $sheet->getCell([$c + 1, $i + 1]);
                is_int($value) || is_float($value)
                    ? $cell->setValueExplicit($value, DataType::TYPE_NUMERIC)
                    : $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            }
        }
        $last = Coordinate::stringFromColumnIndex(count($headers));
        for ($c = 1; $c <= count($headers); $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');
        return $book;
    }

    /**
     * @param string[] $headers
     * @param array<int, array<int, mixed>> $rows
     */
    public static function download(string $title, array $headers, array $rows, string $filename): never
    {
        $book = self::build($title, $headers, $rows);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        (new Xlsx($book))->save('php://output');
        exit;
    }
}
