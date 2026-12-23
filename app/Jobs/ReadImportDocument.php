<?php

namespace App\Jobs;

use App\Models\SuperAdmin\DataImport;
use App\Services\Gemini\GeminiException;
use App\Support\Import\DocumentReader;
use App\Support\Import\ImportChecker;
use App\Support\Import\ImportException;
use App\Support\Import\ImportFields;
use App\Support\Import\SheetReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Reads an uploaded PDF or the photos of a list (DocumentReader), one page or
 * photo a run, then queues itself for the next: a page can take the AI most
 * of a minute. Each page's rows are saved with the note of where it stopped,
 * in one save, so a run cut short reads that page again and nothing twice.
 * When the last is read the file is checked as an Excel file is, and waits
 * on the check screen; the uploaded files are deleted.
 */
class ReadImportDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 110;

    /** Times in a row the AI may be too busy before the page is left for a person to try again. */
    private const BUSY_TRIES = 5;

    public function __construct(public int $importId)
    {
    }

    public function handle(): void
    {
        $lock = Cache::lock('data-import-read:' . $this->importId, 150);
        if (!$lock->get()) {
            return;
        }

        try {
            $next = $this->run();
        } finally {
            $lock->release();
        }

        if ($next === 'more') {
            self::dispatch($this->importId);
        } elseif ($next === 'later') {
            self::dispatch($this->importId)->delay(now()->addMinute());
        }
    }

    /** Reads one page or photo; what comes next: 'more', 'later' (the AI is busy) or nothing. */
    private function run(): ?string
    {
        $import = DataImport::find($this->importId);
        if (!$import || !$import->reading() || $import->option('read_error')) {
            return null;
        }

        $files = (array) $import->option('files', []);
        $at    = (array) $import->option('at', ['file' => 0, 'page' => 1]);
        $file  = $files[$at['file']] ?? null;
        if (!$file) {
            $this->finish($import);
            return null;
        }

        $pdf   = $file['type'] === 'application/pdf';
        $label = $pdf ? 'Page ' . $at['page'] : 'Photo ' . ($at['file'] + 1);

        try {
            $read = DocumentReader::read($import->fileBytes($file), $file['type'], $import->kind, $pdf ? (int) $at['page'] : null, $import->columns ?? []);
        } catch (GeminiException $e) {
            if (in_array($e->status, [0, 408, 429], true) || $e->status >= 500) {
                $busy = (int) $import->option('busy', 0) + 1;
                if ($busy <= self::BUSY_TRIES) {
                    $import->setOption('busy', $busy);
                    $import->save();
                    return 'later';
                }

                return $this->fail($import, 'Super LMS AI is very busy right now. Please press Try again in a few minutes.');
            }
            logger()->warning('import: the AI could not read a page', ['import' => $import->id, 'status' => $e->status]);

            return $this->fail($import, "{$label} could not be read by Super LMS AI. Please press Try again.");
        } catch (ImportException $e) {
            return $this->fail($import, $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return $this->fail($import, "{$label} could not be read. Please press Try again.");
        }

        // How many pages the PDF has: the file says so, else the AI did on page 1.
        if ($pdf && empty($file['pages'])) {
            $files[$at['file']]['pages'] = $file['pages'] = min(DocumentReader::MAX_PAGES, $read['pages'] ?? 1);
        }

        [$columns, $rows] = self::align($import->columns ?? [], $read['headings'], $read['rows']);
        if (count($columns) > SheetReader::MAX_COLUMNS) {
            return $this->fail($import, 'The list has more than ' . SheetReader::MAX_COLUMNS . ' columns. Please leave out the ones not needed.');
        }
        if ($import->rows()->count() + count($rows) > SheetReader::MAX_ROWS) {
            return $this->fail($import, 'The file has more than ' . number_format(SheetReader::MAX_ROWS) . ' rows. Please upload it in parts.');
        }

        $next = $pdf && $at['page'] < ($file['pages'] ?? 1)
            ? ['file' => $at['file'], 'page' => $at['page'] + 1]
            : ['file' => $at['file'] + 1, 'page' => 1];

        DB::transaction(function () use ($import, $columns, $rows, $files, $next, $label) {
            $now = now();
            foreach (array_chunk($rows, 200, true) as $chunk) {
                DB::table('data_import_rows')->insert(array_map(fn ($cells, $i) => [
                    'data_import_id' => $import->id,
                    'row_no'         => $i + 1,
                    'sheet'          => $label,
                    'raw'            => Crypt::encryptString(json_encode($cells)),
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ], $chunk, array_keys($chunk)));
            }

            $import->columns = $columns;
            $import->setOption('files', $files);
            $import->setOption('at', $next);
            $import->setOption('busy', 0);
            $import->setOption('read', [...(array) $import->option('read', []), ['label' => $label, 'rows' => count($rows)]]);
            $import->setOption('sheets', [...(array) $import->option('sheets', []), $label]);
            $import->save();
        });

        return 'more';
    }

    /** Every page read: checked as an Excel file is, then on to the check screen. */
    private function finish(DataImport $import): void
    {
        if (!$import->rows()->exists()) {
            $this->fail($import, $import->kind === ImportFields::TEACHERS
                ? 'No list of teachers was found in this file.'
                : 'No list of students was found in this file.');
            return;
        }

        $import->update(['mapping' => ImportFields::guess($import->kind, $import->columns ?? []), 'status' => 'draft']);
        $import->forgetFiles();
        (new ImportChecker($import))->checkAll();
    }

    private function fail(DataImport $import, string $why): ?string
    {
        $import->setOption('read_error', $why);
        $import->save();

        return null;
    }

    /**
     * A page's headings and rows put in the columns found so far: a heading
     * already there by its words keeps its place, a new one goes at the end.
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    public static function align(array $columns, array $headings, array $rows): array
    {
        $known = [];
        foreach ($columns as $i => $c) {
            $known[ImportFields::plain($c)] ??= $i;
        }

        $place = [];
        foreach ($headings as $i => $h) {
            $key = ImportFields::plain($h);
            if ($h !== '' && isset($known[$key]) && !in_array($known[$key], $place, true)) {
                $place[$i] = $known[$key];
                continue;
            }
            $columns[] = $h !== '' ? $h : 'Column ' . (count($columns) + 1);
            $place[$i] = $known[$key] = count($columns) - 1;
        }

        $out = [];
        foreach ($rows as $cells) {
            // A row with more cells than headings: the rest are columns too.
            for ($i = count($place); $i < count($cells); $i++) {
                $columns[] = 'Column ' . (count($columns) + 1);
                $place[$i] = count($columns) - 1;
            }
            $line = array_fill(0, count($columns), '');
            foreach ($cells as $i => $cell) {
                $line[$place[$i]] = $cell;
            }
            $out[] = $line;
        }

        return [array_values($columns), array_map(fn ($l) => array_pad($l, count($columns), ''), $out)];
    }
}
