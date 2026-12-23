<?php

namespace App\Support\Import;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads a school's Excel or CSV file into headings and lines.
 *
 * The headings need not be on the first line (a school's name often is), and a
 * file with a sheet for each class is read whole: every sheet whose headings
 * name the same things goes in, its columns laid under the first sheet's.
 *
 * Only values are read. A formula is never worked out — the answer Excel saved
 * with it is taken — so a file cannot make the server do anything.
 */
class SheetReader
{
    public const MAX_ROWS    = 3000;
    public const MAX_COLUMNS = 60;

    /** How far down the headings may be. */
    private const HEADING_WITHIN = 20;

    /** An .xlsx is a zip: how large it may be once opened. */
    private const MAX_UNZIPPED = 200 * 1024 * 1024;

    /**
     * @return array{columns: list<string>, rows: list<array{sheet: string, row_no: int, cells: list<string>}>, sheets: list<string>, left_out: list<string>}
     *
     * @throws ImportException
     */
    public static function read(string $path, string $kind): array
    {
        $book = self::open($path);

        try {
            $columns = [];
            $rows    = [];
            $read    = [];
            $leftOut = [];
            $byField = [];   // field => column, as the first sheet that had it
            $byName  = [];   // plain heading => column

            foreach ($book->getWorksheetIterator() as $sheet) {
                $grid = self::grid($sheet);
                if ($grid === []) {
                    continue;
                }

                $at = self::headingRow($grid, $kind);
                if ($at === null) {
                    $leftOut[] = $sheet->getTitle();
                    continue;
                }

                // Where each of this sheet's columns goes in the whole.
                $guess  = array_flip(ImportFields::guess($kind, $grid[$at]));
                $places = [];
                foreach ($grid[$at] as $i => $heading) {
                    $name  = ImportFields::plain($heading);
                    $field = $guess[$i] ?? null;
                    $place = ($field !== null ? ($byField[$field] ?? null) : null) ?? ($name !== '' ? ($byName[$name] ?? null) : null);

                    // Two columns of one sheet never land on one place.
                    if ($place === null || in_array($place, $places, true)) {
                        if ($name === '' && !self::columnHasValues($grid, $at, $i)) {
                            continue;
                        }
                        $place     = count($columns);
                        $columns[] = $heading !== '' ? mb_substr($heading, 0, 100) : 'Column ' . ($i + 1);
                    }
                    if ($field !== null) {
                        $byField[$field] ??= $place;
                    }
                    if ($name !== '') {
                        $byName[$name] ??= $place;
                    }
                    $places[$i] = $place;
                }

                $before = count($rows);
                foreach ($grid as $rowNo => $cells) {
                    if ($rowNo <= $at) {
                        continue;
                    }
                    $line = [];
                    foreach ($places as $i => $place) {
                        if (($cells[$i] ?? '') !== '') {
                            $line[$place] = $cells[$i];
                        }
                    }
                    // A line with one cell filled is a heading or a total, not a person.
                    if (count($line) < 2 || self::repeatsHeadings($line, $places, $grid[$at])) {
                        continue;
                    }
                    $rows[] = ['sheet' => $sheet->getTitle(), 'row_no' => $rowNo, 'cells' => $line];
                    if (count($rows) > self::MAX_ROWS) {
                        throw new ImportException('This file has more than ' . number_format(self::MAX_ROWS) . ' rows. Please split it into smaller files.');
                    }
                }
                count($rows) > $before ? $read[] = $sheet->getTitle() : $leftOut[] = $sheet->getTitle();
            }
        } finally {
            $book->disconnectWorksheets();
        }

        if ($columns === []) {
            throw new ImportException('Could not find the column headings. The file needs a row with headings like Name, Class and Mobile above the list.');
        }
        if ($rows === []) {
            throw new ImportException('The file has headings but no rows under them.');
        }

        // Every line as long as the headings.
        $blank = array_fill(0, count($columns), '');
        foreach ($rows as &$row) {
            $row['cells'] = array_replace($blank, $row['cells']);
        }
        unset($row);

        return ['columns' => $columns, 'rows' => $rows, 'sheets' => $read, 'left_out' => $leftOut];
    }

    /**
     * Every sheet of a file as its rows of cells (text), blank rows left out:
     * for lists that are not of people (the school's classes, Import → Classes).
     * Opened and read with the same care as read().
     *
     * @return list<array{title: string, grid: array<int, list<string>>}>
     *
     * @throws ImportException
     */
    public static function sheets(string $path): array
    {
        $book = self::open($path);

        try {
            $sheets = [];
            foreach ($book->getWorksheetIterator() as $sheet) {
                $grid = self::grid($sheet);
                if ($grid !== []) {
                    $sheets[] = ['title' => (string) $sheet->getTitle(), 'grid' => $grid];
                }
            }
        } finally {
            $book->disconnectWorksheets();
        }

        return $sheets;
    }

    // ─────────────────────────────────────────────────────────────────────

    /** Opened by what the file is, not by what it is called. */
    private static function open(string $path)
    {
        $head = (string) @file_get_contents($path, false, null, 0, 2048);
        if ($head === '') {
            throw new ImportException('This file is empty.');
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            self::refuseHuge($path);
            $reader = new Xlsx();
        } elseif (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            $reader = new Xls();
        } elseif (preg_match('/<(?:html|table|\?xml|!doctype)/i', $head)) {
            // What many portals hand out as ".xls" is a web page.
            throw new ImportException('This is a web page saved as Excel. Open it in Excel, choose Save As → Excel Workbook (.xlsx), and upload that file.');
        } elseif (str_starts_with($head, '%PDF')) {
            throw new ImportException('This is a PDF. Please upload the list as an Excel or CSV file.');
        } elseif (preg_match('/[\x00-\x08\x0E-\x1F]/', substr($head, 0, 512)) && !str_starts_with($head, "\xFF\xFE") && !str_starts_with($head, "\xFE\xFF")) {
            throw new ImportException('This is not an Excel or CSV file.');
        } else {
            $reader = new Csv();
            $reader->setInputEncoding(Csv::guessEncoding($path, 'CP1252'));
        }

        $reader->setReadDataOnly(true);
        $reader->setReadFilter(new class implements IReadFilter {
            public function readCell($columnAddress, $row, $worksheetName = '')
            {
                return $row <= SheetReader::MAX_ROWS + 100
                    && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($columnAddress) <= SheetReader::MAX_COLUMNS;
            }
        });

        try {
            return $reader->load($path);
        } catch (\Throwable $e) {
            logger()->info('import: file not readable', ['error' => $e->getMessage()]);
            throw new ImportException('This file could not be opened. If it has a password, remove it; otherwise save it again as .xlsx and upload that.');
        }
    }

    /** A small file that opens into gigabytes is not a school's list. */
    private static function refuseHuge(string $path): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new ImportException('This file could not be opened. Please save it again as .xlsx and upload that.');
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $zip->close();

        if ($size > self::MAX_UNZIPPED) {
            throw new ImportException('This file is too large. Copy just the list into a new Excel file and upload that.');
        }
    }

    /** @return array<int, list<string>> row number => its cells as text; blank rows left out */
    private static function grid(Worksheet $sheet): array
    {
        $grid = [];
        foreach ($sheet->getCoordinates() as $at) {
            $cell = $sheet->getCell($at);
            $text = self::text($cell);
            if ($text !== '') {
                $grid[$cell->getRow()][\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($cell->getColumn()) - 1] = $text;
            }
        }
        ksort($grid);

        $width = 0;
        foreach ($grid as $cells) {
            $width = max($width, max(array_keys($cells)) + 1);
        }

        return array_map(fn ($cells) => array_replace(array_fill(0, $width, ''), $cells), $grid);
    }

    /** A cell as text: a long number in full (9876543210, not 9.9E+9). */
    private static function text(Cell $cell): string
    {
        $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();

        if ($cell->getDataType() === DataType::TYPE_ERROR || $value === null || is_bool($value) || is_array($value)) {
            return '';
        }
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }
        if (is_float($value)) {
            $value = floor($value) === $value && abs($value) < 1e15 ? number_format($value, 0, '', '') : (string) $value;
        }

        $text = (string) $value;
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        // Spaces and invisible characters a copy-paste brings along.
        $text = preg_replace('/[\x{200B}-\x{200F}\x{FEFF}]+/u', '', $text);
        $text = preg_replace('/[\s\p{Z}]+/u', ' ', (string) $text);
        $text = trim((string) $text);

        return in_array(mb_strtolower($text), ['#n/a', '#ref!', '#value!', '#name?', '#div/0!'], true) ? '' : mb_substr($text, 0, 1000);
    }

    /** The row that names the most fields, the name among them. */
    private static function headingRow(array $grid, string $kind): ?int
    {
        $best  = null;
        $most  = 2;   // more than two: "Name" and "Class" alone may be a title line
        $tried = 0;

        foreach ($grid as $rowNo => $cells) {
            if (++$tried > self::HEADING_WITHIN) {
                break;
            }
            $guess = ImportFields::guess($kind, $cells);
            if (isset($guess['name']) && count($guess) > $most) {
                $most = count($guess);
                $best = $rowNo;
            }
        }

        return $best;
    }

    private static function columnHasValues(array $grid, int $at, int $column): bool
    {
        foreach ($grid as $rowNo => $cells) {
            if ($rowNo > $at && ($cells[$column] ?? '') !== '') {
                return true;
            }
        }

        return false;
    }

    /** The headings printed again on the next page of the list. */
    private static function repeatsHeadings(array $line, array $places, array $headings): bool
    {
        $same = 0;
        foreach ($places as $i => $place) {
            if (isset($line[$place]) && ImportFields::plain($line[$place]) === ImportFields::plain($headings[$i])) {
                $same++;
            }
        }

        return $same >= 2 && $same >= count($line) / 2;
    }
}
