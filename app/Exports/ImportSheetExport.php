<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * A sheet of plain text for Import: the empty sample a school fills in, and
 * the rows that were not added. Every cell is text, so a mobile or Aadhaar
 * number keeps all its digits and nothing in a school's file can turn into a
 * formula in ours.
 *
 * @see \App\Livewire\SuperAdmin\DataImport
 */
class ImportSheetExport implements WithMultipleSheets
{
    /** @param list<array{title: string, headings: list<string>, rows: list<list<string>>, fill: bool}> $sheets */
    public function __construct(private array $sheets)
    {
    }

    public function sheets(): array
    {
        return array_map(fn ($s) => new class($s) extends StringValueBinder implements FromArray, ShouldAutoSize, WithEvents, WithStrictNullComparison, WithTitle, \Maatwebsite\Excel\Concerns\WithCustomValueBinder {
            public function __construct(private array $sheet)
            {
            }

            public function array(): array
            {
                return [$this->sheet['headings'], ...$this->sheet['rows']];
            }

            public function title(): string
            {
                return $this->sheet['title'];
            }

            public function registerEvents(): array
            {
                return [AfterSheet::class => function (AfterSheet $event) {
                    $sheet = $event->sheet->getDelegate();
                    $last  = Coordinate::stringFromColumnIndex(max(1, count($this->sheet['headings'])));
                    $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
                    $sheet->freezePane('A2');

                    // The cells to fill in are text too, or Excel would eat a
                    // leading zero and shorten a 12-digit number.
                    if ($this->sheet['fill'] ?? false) {
                        $sheet->getStyle("A2:{$last}1000")->getNumberFormat()->setFormatCode('@');
                    }
                }];
            }
        }, $this->sheets);
    }
}
