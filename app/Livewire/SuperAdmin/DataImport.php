<?php

namespace App\Livewire\SuperAdmin;

use App\Exports\ImportSheetExport;
use App\Jobs\ReadImportDocument;
use App\Jobs\RunDataImport;
use App\Jobs\SendImportWelcomes;
use App\Models\Organization;
use App\Models\SuperAdmin\DataImport as Import;
use App\Models\SuperAdmin\DataImportRow;
use App\Services\WelcomeSms;
use App\Support\Import\ClassMatcher;
use App\Support\Import\DocumentReader;
use App\Support\Import\ImportChecker;
use App\Support\Import\ImportException;
use App\Support\Import\ImportFields;
use App\Support\Import\SheetReader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Livewire\WithoutUrlPagination;
use Maatwebsite\Excel\Facades\Excel;
use WireUi\Traits\WireUiActions;

/**
 * Super Admin → Students / Teachers → Import: a school's Excel or CSV list —
 * or a PDF or photos of it, read by the AI (ReadImportDocument) — read, checked on screen, corrected where needed, and only then — on Import,
 * and a yes to its question — added to the school in the background.
 *
 * The file's lines are kept in data_import_rows, not in this component, so a
 * long list costs a click nothing and the page can be closed meanwhile.
 */
class DataImport extends Component
{
    // Its pages are not in the address: that `page` is the Students / Teachers list's.
    use WireUiActions, WithFileUploads, WithPagination, WithoutUrlPagination;

    /** Sheets of our own sample file: nobody needs telling they were passed over. */
    private const SAMPLE_SHEETS = ['How to fill', 'Classes'];

    #[Locked]
    public string $kind = ImportFields::STUDENTS;

    /**
     * Schools → a school → Other → Import (App\Livewire\SuperAdmin\SchoolImport):
     * this school only, with no school to pick, and only while its Import is on.
     */
    #[Locked]
    public ?int $school = null;

    public string $orgId = '';
    public        $file  = null;

    /** Several photos of a list's pages: each comes up on its own as $photo (S3 takes one file at a time). */
    #[Locked]
    public array $photos = [];
    public       $photo  = null;

    public ?int   $importId = null;
    public string $tab      = 'all';
    public ?int   $openRow  = null;

    // ─── The question before adding ──────────────────────────────────────
    public bool   $asking  = false;
    public string $active  = '';        // '1' can log in, '0' cannot — must be picked
    public string $welcome = 'later';   // now | later

    /** $school: on that school's Import page; $open: one of its imports to show at once (prepared by Super LMS AI). */
    public function mount(string $kind, ?int $school = null, ?int $open = null): void
    {
        $this->kind = $kind === ImportFields::TEACHERS ? ImportFields::TEACHERS : ImportFields::STUDENTS;

        if ($locked = $this->lockedSchool()) {
            $this->orgId = (string) $locked;
        }

        if ($school) {
            abort_if($locked && $locked !== $school, 403);
            $this->school = $school;
            $this->orgId  = (string) $school;

            if ($open && ($import = $this->mine()->find($open))) {
                $this->show($import);
            }
        }
    }

    /** On a school's Import page, whether its Import is still on (Other tab). */
    private function importOff(): bool
    {
        return $this->school !== null && !\App\Support\SchoolTools::importOn($this->school);
    }

    // ─── 1. The file ─────────────────────────────────────────────────────

    public function updatedFile(): void
    {
        $this->resetErrorBag(['file', 'photo']);
        if ($this->file) {
            $this->photos = [];
        }
    }

    public function updatedPhoto(): void
    {
        $this->resetErrorBag(['file', 'photo']);
        $photo       = $this->photo;
        $this->photo = null;
        if (!$photo instanceof TemporaryUploadedFile) {
            return;
        }

        if ($photo->getSize() > 10 * 1024 * 1024) {
            $this->addError('file', '“' . $photo->getClientOriginalName() . '” is bigger than 10 MB.');
        } elseif (count($this->photos) >= DocumentReader::MAX_PHOTOS) {
            $this->addError('file', 'Up to ' . DocumentReader::MAX_PHOTOS . ' photos at a time.');
        } else {
            $this->photos[] = $photo;
            $this->file     = null;
        }
    }

    public function removePhoto(int $i): void
    {
        unset($this->photos[$i]);
        $this->photos = array_values($this->photos);
    }

    public function read(): void
    {
        $this->validate([
            'orgId' => 'required|integer',
            'file'  => $this->photos ? 'nullable' : 'required|file|max:10240',
        ], [
            'orgId.required' => 'Please choose a school.',
            'file.required'  => 'Please choose a file.',
            'file.max'       => 'The file must be 10 MB or smaller.',
        ]);

        $org = $this->school((int) ($this->school ?: $this->orgId));
        if (!$org) {
            $this->addError('orgId', 'Please choose a school.');
            return;
        }
        if ($this->importOff()) {
            $this->addError('file', 'Import is turned off for this school.');
            return;
        }

        // A PDF or photos: read by the AI in the background.
        if ($this->photos) {
            $this->readDocument($org, $this->photos);
            return;
        }
        try {
            $bytes = $this->file->get();
        } catch (\Throwable $e) {
            report($e);
            $this->addError('file', 'This file could not be read. Please choose it again.');
            return;
        }
        if (DocumentReader::typeOf($bytes)) {
            $this->readDocument($org, [$this->file]);
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'import');
        try {
            // Uploads wait on S3; the reader needs a file of its own.
            file_put_contents($path, $bytes);
            $sheet = SheetReader::read($path, $this->kind);
        } catch (ImportException $e) {
            $this->addError('file', $e->getMessage());
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError('file', 'This file could not be read. Please save it again as .xlsx and upload that.');
            return;
        } finally {
            @unlink($path);
        }

        $import = DB::transaction(function () use ($org, $sheet) {
            $import = Import::create([
                'organization_id' => $org->id,
                'created_by'      => Auth::id(),
                'kind'            => $this->kind,
                'file_name'       => Str::limit((string) $this->file->getClientOriginalName(), 200, ''),
                'columns'         => $sheet['columns'],
                'mapping'         => ImportFields::guess($this->kind, $sheet['columns']),
                'options'         => ['sheets' => $sheet['sheets'], 'left_out' => array_values(array_diff($sheet['left_out'], self::SAMPLE_SHEETS))],
            ]);

            $now = now();
            foreach (array_chunk($sheet['rows'], 200) as $chunk) {
                DB::table('data_import_rows')->insert(array_map(fn ($row) => [
                    'data_import_id' => $import->id,
                    'row_no'         => $row['row_no'],
                    'sheet'          => mb_substr($row['sheet'], 0, 100),
                    'raw'            => Crypt::encryptString(json_encode($row['cells'])),
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ], $chunk));
            }

            return $import;
        });

        (new ImportChecker($import))->checkAll();

        $this->file = null;
        $this->show($import);
    }

    /**
     * One PDF, or photos of a list's pages: kept (encrypted) and read page by
     * page by the AI; the check screen follows when every page is read.
     *
     * @param  array<int, TemporaryUploadedFile>  $uploads
     */
    private function readDocument(Organization $org, array $uploads): void
    {
        if (!DocumentReader::configured()) {
            $this->addError('file', 'PDFs and photos are read by Super LMS AI, which is not set up. Please upload an Excel or CSV file.');
            return;
        }

        $uploads = array_values(array_filter($uploads, fn ($u) => $u instanceof TemporaryUploadedFile));
        $many    = count($uploads) > 1;
        $import  = Import::create([
            'organization_id' => $org->id,
            'created_by'      => Auth::id(),
            'kind'            => $this->kind,
            'status'          => 'reading',
            'file_name'       => $many ? count($uploads) . ' photos' : Str::limit((string) $uploads[0]->getClientOriginalName(), 200, ''),
            'columns'         => [],
            'mapping'         => [],
            'options'         => ['source' => 'ai', 'at' => ['file' => 0, 'page' => 1], 'sheets' => [], 'read' => []],
        ]);

        $kept = [];
        try {
            foreach ($uploads as $n => $upload) {
                $name  = (string) $upload->getClientOriginalName();
                $bytes = $upload->get();
                $type  = DocumentReader::typeOf($bytes);
                $pages = $type === 'application/pdf' ? DocumentReader::pdfPages($bytes) : null;

                $why = match (true) {
                    !$type                                     => "“{$name}” is not a PDF or a photo.",
                    $many && $type === 'application/pdf'       => 'Choose photos only, or one PDF.',
                    strlen($bytes) > 10 * 1024 * 1024          => "“{$name}” is bigger than 10 MB.",
                    $pages !== null && $pages > DocumentReader::MAX_PAGES => 'The PDF has more than ' . DocumentReader::MAX_PAGES . ' pages. Please upload it in parts.',
                    default                                    => null,
                };
                if ($why) {
                    throw new ImportException($why);
                }

                $kept[] = $import->keepFile($n, $bytes, $type, $name, $pages);
                unset($bytes);
            }
            $import->setOption('files', $kept);
            $import->save();
        } catch (\Throwable $e) {
            $import->setOption('files', $kept);
            $import->forgetFiles();
            $import->delete();
            if (!$e instanceof ImportException) {
                report($e);
            }
            $this->addError('file', $e instanceof ImportException ? $e->getMessage() : 'This file could not be kept for reading. Please try again.');
            return;
        }

        ReadImportDocument::dispatch($import->id);

        $this->reset('file', 'photos', 'photo');
        $this->show($import);
    }

    /** Reading stopped (the AI busy, a page it could not read): from the page it stopped at. */
    public function readAgain(): void
    {
        $import = $this->import();
        if (!$import?->reading() || (!$import->option('read_error') && !$import->stalled())) {
            return;
        }

        $import->setOption('read_error', null);
        $import->setOption('busy', 0);
        $import->save();
        ReadImportDocument::dispatch($import->id);
    }

    /** The empty file a school fills in, with how to fill it and the school's classes beside it. */
    public function exportSample()
    {
        $fields = ImportFields::for($this->kind);
        $sheets = [[
            'title'    => ucfirst($this->kind),
            'headings' => array_values(array_map(fn ($f) => $f['label'] . ($f['required'] ? ' *' : ''), $fields)),
            'rows'     => [],
            'fill'     => true,
        ], [
            'title'    => 'How to fill',
            'headings' => ['Column', 'Must be filled', 'Example'],
            'rows'     => array_values(array_map(fn ($f) => [$f['label'], $f['required'] ? 'Yes' : 'No', $f['example']], $fields)),
            'fill'     => false,
        ]];

        $orgId = (int) ($this->school ?: $this->orgId);
        $org   = $orgId ? $this->school($orgId) : null;
        if ($org && $this->kind === ImportFields::STUDENTS) {
            $sheets[] = [
                'title'    => 'Classes',
                'headings' => ['Class', 'Sections'],
                'rows'     => (new ClassMatcher((int) $org->id))->classes()
                    ->map(fn ($c) => [$c['name'], implode(', ', array_column($c['sections'], 'name'))])->values()->all(),
                'fill'     => false,
            ];
        }

        return $this->download($sheets, 'superlms-' . $this->kind . '-sample.xlsx');
    }

    // ─── 2. Checking ─────────────────────────────────────────────────────

    /** This field is in that column ('' = not in the file). */
    public function setColumn(string $field, string $column): void
    {
        $import = $this->editable();
        if (!$import || !isset(ImportFields::for($this->kind)[$field])) {
            return;
        }

        $mapping = $import->mapping ?? [];
        unset($mapping[$field]);
        if ($column !== '' && isset($import->columns[(int) $column])) {
            // A column is one thing only: the field that had it lets go.
            $mapping         = array_filter($mapping, fn ($c) => (int) $c !== (int) $column);
            $mapping[$field] = (int) $column;
        }

        $import->update(['mapping' => $mapping]);
        (new ImportChecker($import))->checkAll();
        $this->resetPage();
    }

    /** Every line whose class and section are written so goes into this class and section. */
    public function setClass(string $key, string $standardId, string $sectionId = ''): void
    {
        if (!$import = $this->editable()) {
            return;
        }

        $map = (array) $import->option('class_map', []);
        unset($map[$key]);
        if ((int) $standardId) {
            $map[$key] = ['standard_id' => (int) $standardId, 'section_id' => (int) $sectionId ?: null];
        }

        $import->setOption('class_map', $map);
        $import->save();
        (new ImportChecker($import))->checkAll();
    }

    /** One detail of one line, corrected on screen. */
    public function fix(int $rowId, string $field, string $value): void
    {
        if (!isset(ImportFields::for($this->kind)[$field]) || in_array($field, ['class', 'section'], true)) {
            return;
        }
        $this->change($rowId, [$field => mb_substr(trim($value), 0, 1000)]);
    }

    public function fixClass(int $rowId, string $standardId, string $sectionId = ''): void
    {
        $this->change($rowId, ['standard_id' => (int) $standardId ?: null, 'section_id' => (int) $sectionId ?: null]);
    }

    private function change(int $rowId, array $edits): void
    {
        $import = $this->editable();
        $row    = $import?->rows()->where('status', '!=', 'added')->find($rowId);
        if (!$row) {
            return;
        }

        $row->edits = array_merge($row->edits ?? [], $edits);
        $row->save();
        (new ImportChecker($import))->checkOne($row);
    }

    /** Leave a line out, or take it back in. */
    public function toggleSkip(int $rowId): void
    {
        $import = $this->editable();
        $row    = $import?->rows()->where('status', '!=', 'added')->find($rowId);
        if (!$row) {
            return;
        }

        $row->update(['skip' => !$row->skip]);
        (new ImportChecker($import))->checkOne($row);
    }

    public function toggleRow(int $rowId): void
    {
        $this->openRow = $this->openRow === $rowId ? null : $rowId;
    }

    public function showTab(string $tab): void
    {
        $this->tab     = $tab;
        $this->openRow = null;
        $this->resetPage();
    }

    // ─── 3. Adding ───────────────────────────────────────────────────────

    public function ask(): void
    {
        $import = $this->editable();
        if (!$import || $import->counts()['ready'] === 0) {
            return;
        }
        $this->resetErrorBag('active');
        $this->asking = true;
    }

    public function start(): void
    {
        if (!in_array($this->active, ['0', '1'], true)) {
            $this->addError('active', 'Please choose one.');
            return;
        }
        $this->resetErrorBag('active');

        $import = $this->editable();
        if (!$import || $this->importOff()) {
            $this->asking = false;
            if ($import) {
                $this->notification()->error('Import is turned off for this school.');
            }
            return;
        }

        $ready = $import->counts()['ready'];
        $import->setOption('active', $this->active === '1');

        // Import pressed twice starts it once: only one of them finds it waiting.
        $begun = $ready > 0 && Import::whereKey($import->id)->whereIn('status', ['draft', 'done'])->update([
            'status'      => 'queued',
            'options'     => json_encode($import->options),
            'total'       => $ready,
            'done'        => 0,
            'welcome'     => $this->welcome === 'now' ? 'queued' : 'none',
            'started_at'  => null,
            'finished_at' => null,
            'updated_at'  => now(),
        ]);

        $this->asking  = false;
        $this->openRow = null;

        if ($begun) {
            RunDataImport::dispatch($import->id);
        }
    }

    /** The server was restarted under it: carry on from where it stopped. */
    public function resume(): void
    {
        $import = $this->import();
        if (!$import?->stalled()) {
            return;
        }

        $welcoming = $import->welcoming();
        $import->touch();
        match (true) {
            $import->reading() => ReadImportDocument::dispatch($import->id),
            $welcoming         => SendImportWelcomes::dispatch($import->id),
            default            => RunDataImport::dispatch($import->id),
        };
    }

    /** After an import: back to the lines that were not added, to correct and send them. */
    public function fixRest(): void
    {
        $import = $this->import();
        if (!$import || $import->status !== 'done' || $import->welcoming()) {
            return;
        }

        $import->update(['status' => 'draft']);
        (new ImportChecker($import))->checkAll();
        $this->showTab('all');
    }

    public function sendWelcomes(): void
    {
        $import = $this->import();
        if (!$import || $import->status !== 'done' || $this->unwelcomed($import) === 0) {
            return;
        }

        if (Import::whereKey($import->id)->whereIn('welcome', ['none', 'sent'])->update(['welcome' => 'queued', 'updated_at' => now()])) {
            SendImportWelcomes::dispatch($import->id);
        }
    }

    /** The lines not added, as they came, each with what is wrong — to send back to the school. */
    public function exportLeftOut()
    {
        $import = $this->import();
        if (!$import) {
            return null;
        }

        $rows = [];
        foreach ($import->rows()->where('status', '!=', 'added')->orderBy('id')->cursor() as $row) {
            $why    = array_merge(array_values($row->errors ?? []), $row->status === 'error' ? [] : ($row->notes ?? []));
            $rows[] = [...array_map('strval', array_values($row->raw ?? [])), implode(' ', $why) ?: ($row->skip ? 'Left out' : '')];
        }

        return $this->download([[
            'title'    => ucfirst($this->kind),
            'headings' => [...($import->columns ?? []), 'What to correct'],
            'rows'     => $rows,
            'fill'     => false,
        ]], 'not-added-' . (Str::slug((string) $import->organization?->name) ?: 'school') . '.xlsx');
    }

    // ─── Files of before ─────────────────────────────────────────────────

    public function open(int $id): void
    {
        if ($import = $this->mine()->find($id)) {
            $this->show($import);
        }
    }

    /** Away with this file and all its lines; whoever was added from it stays. */
    public function discard(int $id): void
    {
        $import = $this->mine()->find($id);
        if ($import && !$import->working() && !$import->welcoming()) {
            $import->forgetFiles();   // a PDF or photos not read to the end
            $import->rows()->delete();
            $import->delete();
        }
        if ($this->importId === $id) {
            $this->startOver();
        }
    }

    public function startOver(): void
    {
        $this->reset('importId', 'file', 'photos', 'photo', 'tab', 'openRow', 'asking', 'active', 'welcome');
        $this->resetErrorBag();
        $this->resetPage();
    }

    // ─────────────────────────────────────────────────────────────────────

    private function show(Import $import): void
    {
        $this->reset('tab', 'openRow', 'asking', 'active', 'welcome');
        $this->importId = $import->id;
        $this->orgId    = (string) $import->organization_id;
        $this->resetErrorBag();
        $this->resetPage();
    }

    /** The one school a sub super-admin is limited to, if any. */
    private function lockedSchool(): ?int
    {
        $user = Auth::user();

        return $user && $user->isSubSuperAdmin() ? $user->allowedOrganizationId() : null;
    }

    private function school(int $id): ?Organization
    {
        $locked = $this->lockedSchool();

        return ($locked && $locked !== $id) || ($this->school && $this->school !== $id) ? null : Organization::find($id);
    }

    /** This person's own files of this kind, of the schools they may see (on a school's page, of that school). */
    private function mine()
    {
        $locked = $this->lockedSchool();

        return Import::where('created_by', Auth::id())->where('kind', $this->kind)
            ->when($locked, fn ($q) => $q->where('organization_id', $locked))
            ->when($this->school, fn ($q) => $q->where('organization_id', $this->school));
    }

    private function import(): ?Import
    {
        return $this->importId ? $this->mine()->find($this->importId) : null;
    }

    /** The open file, while its lines may still be changed. */
    private function editable(): ?Import
    {
        $import = $this->import();

        return $import?->status === 'draft' ? $import : null;
    }

    private function unwelcomed(Import $import): int
    {
        return $import->rows()->where('status', 'added')->whereNull('welcomed_at')->count();
    }

    private function download(array $sheets, string $name)
    {
        $xlsx = Excel::raw(new ImportSheetExport($sheets), \Maatwebsite\Excel\Excel::XLSX);

        return response()->streamDownload(function () use ($xlsx) {
            echo $xlsx;
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * What a box on screen shows for a detail: as it will be saved, else as the
     * file has it. Not public: a public method could be called from the browser
     * with any line's id. The view has it as $shown.
     */
    private function shown(DataImportRow $row, string $field): string
    {
        $saved = (string) (($row->data ?? [])[$field] ?? '');
        if ($saved === '' || isset(($row->errors ?? [])[$field])) {
            return $row->given($field);
        }

        return in_array($field, ['dob', 'date_of_admission', 'date_of_joining'], true)
            ? Carbon::parse($saved)->format('d/m/Y')
            : $saved;
    }

    /** The classes and sections as the file writes them, and where each goes. */
    private function classGroups(Import $import, ClassMatcher $classes): array
    {
        $map = (array) $import->option('class_map', []);

        // Lines of each group still without a class or section (one placed by hand is not).
        $waiting = $import->rows()->whereNotIn('status', ['added', 'skipped'])->whereNotNull('class_key')->get(['class_key', 'errors'])
            ->filter(fn ($r) => isset(($r->errors ?? [])['class']) || isset(($r->errors ?? [])['section']))
            ->countBy('class_key');

        return $import->rows()->whereNotIn('status', ['added', 'skipped'])->whereNotNull('class_key')
            ->selectRaw('class_key, COUNT(*) as n, MIN(id) as first_id')->groupBy('class_key')->orderBy('first_id')->get()
            ->map(function ($g) use ($classes, $map, $waiting) {
                [$class, $section] = array_pad(explode('|', $g->class_key, 2), 2, '');
                $found = $classes->place($class, $section, [$map[$g->class_key] ?? []]);

                return [
                    'key'      => $g->class_key,
                    'said'     => trim(mb_strtoupper($class) . ($section !== '' ? ' / ' . mb_strtoupper($section) : '')) ?: 'Nothing written',
                    'count'    => (int) $g->n,
                    'standard' => $found['standard'],
                    'section'  => $found['section'],
                    'waiting'  => (int) ($waiting[$g->class_key] ?? 0),
                ];
            })->all();
    }

    public function render()
    {
        $import = $this->import();
        $data   = [
            'import'   => $import,
            'fields'   => ImportFields::for($this->kind),
            'one'      => $this->kind === ImportFields::TEACHERS ? 'teacher' : 'student',
            'many'     => $this->kind,
            'schools'  => collect(),
            'recent'   => collect(),
            // On a school's Import page: no header of its own, no school to pick.
            'embedded' => $this->school !== null,
        ];

        if (!$import) {
            $locked = $this->lockedSchool();

            return view('livewire.super-admin.data-import', [
                'screen'  => 'file',
                'schools' => Organization::when($locked, fn ($q) => $q->whereKey($locked))->orderBy('name')->get(['id', 'name']),
                'recent'  => $this->mine()->with('organization:id,name')->latest('id')->limit(5)->get(),
            ] + $data);
        }

        $counts = $import->counts();
        $data  += ['counts' => $counts, 'channel' => WelcomeSms::on((int) $import->organization_id) ? 'SMS' : 'WhatsApp'];

        if ($import->reading()) {
            $files = (array) $import->option('files', []);
            $pdf   = ($files[0]['type'] ?? '') === 'application/pdf';

            return view('livewire.super-admin.data-import', $data + [
                'screen'    => 'reading',
                'pdf'       => $pdf,
                'readDone'  => count((array) $import->option('read', [])),
                'readTotal' => $pdf ? ($files[0]['pages'] ?? null) : count($files),
                'readError' => $import->option('read_error'),
            ]);
        }

        if ($import->status !== 'draft') {
            return view('livewire.super-admin.data-import', $data + [
                'screen'     => 'adding',
                'unwelcomed' => $this->unwelcomed($import),
                'welcomed'   => $import->rows()->whereNotNull('welcomed_at')->count(),
            ]);
        }

        $classes = $this->kind === ImportFields::STUDENTS ? new ClassMatcher((int) $import->organization_id) : null;
        $rows    = $import->rows()->where('status', '!=', 'added')
            ->when($this->tab === 'ready', fn ($q) => $q->where('status', 'ready'))
            ->when($this->tab === 'error', fn ($q) => $q->whereIn('status', ['error', 'failed']))
            ->when($this->tab === 'duplicate', fn ($q) => $q->where('status', 'duplicate'))
            ->when($this->tab === 'skipped', fn ($q) => $q->where('status', 'skipped'))
            // What needs a person first, then the file's own order.
            ->when($this->tab === 'all', fn ($q) => $q->orderByRaw("CASE WHEN status IN ('error', 'failed') THEN 0 ELSE 1 END"))
            ->orderBy('id')->paginate(50);
        $rows->getCollection()->each->setRelation('import', $import);

        return view('livewire.super-admin.data-import', $data + [
            'screen'  => 'check',
            'shown'   => fn (DataImportRow $row, string $field) => $this->shown($row, $field),
            'rows'    => $rows,
            'classes' => $classes?->classes() ?? collect(),
            'groups'  => $classes ? $this->classGroups($import, $classes) : [],
            'unused'  => array_values(array_diff_key($import->columns ?? [], array_flip(array_map('intval', $import->mapping ?? [])))),
        ]);
    }
}
