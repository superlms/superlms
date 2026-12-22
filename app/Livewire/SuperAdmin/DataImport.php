<?php

namespace App\Livewire\SuperAdmin;

use App\Exports\ImportSheetExport;
use App\Jobs\RunDataImport;
use App\Jobs\SendImportWelcomes;
use App\Models\Organization;
use App\Models\SuperAdmin\DataImport as Import;
use App\Models\SuperAdmin\DataImportRow;
use App\Services\WelcomeSms;
use App\Support\Import\ClassMatcher;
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
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Livewire\WithoutUrlPagination;
use Maatwebsite\Excel\Facades\Excel;
use WireUi\Traits\WireUiActions;

/**
 * Super Admin → Students / Teachers → Import: a school's Excel or CSV list,
 * read, checked on screen, corrected where needed, and only then — on Import,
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

    public string $orgId = '';
    public        $file  = null;

    public ?int   $importId = null;
    public string $tab      = 'all';
    public ?int   $openRow  = null;

    // ─── The question before adding ──────────────────────────────────────
    public bool   $asking  = false;
    public string $active  = '';        // '1' can log in, '0' cannot — must be picked
    public string $welcome = 'later';   // now | later

    public function mount(string $kind): void
    {
        $this->kind = $kind === ImportFields::TEACHERS ? ImportFields::TEACHERS : ImportFields::STUDENTS;

        if ($locked = $this->lockedSchool()) {
            $this->orgId = (string) $locked;
        }
    }

    // ─── 1. The file ─────────────────────────────────────────────────────

    public function updatedFile(): void
    {
        $this->resetErrorBag('file');
    }

    public function read(): void
    {
        $this->validate([
            'orgId' => 'required|integer',
            'file'  => 'required|file|max:10240',
        ], [
            'orgId.required' => 'Please choose a school.',
            'file.required'  => 'Please choose a file.',
            'file.max'       => 'The file must be 10 MB or smaller.',
        ]);

        $org = $this->school((int) $this->orgId);
        if (!$org) {
            $this->addError('orgId', 'Please choose a school.');
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'import');
        try {
            // Uploads wait on S3; the reader needs a file of its own.
            file_put_contents($path, $this->file->get());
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

        $org = (int) $this->orgId ? $this->school((int) $this->orgId) : null;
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
        if (!$import) {
            $this->asking = false;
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
        $welcoming ? SendImportWelcomes::dispatch($import->id) : RunDataImport::dispatch($import->id);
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
            $import->rows()->delete();
            $import->delete();
        }
        if ($this->importId === $id) {
            $this->startOver();
        }
    }

    public function startOver(): void
    {
        $this->reset('importId', 'file', 'tab', 'openRow', 'asking', 'active', 'welcome');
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

        return $locked && $locked !== $id ? null : Organization::find($id);
    }

    /** This person's own files of this kind, of the schools they may see. */
    private function mine()
    {
        $locked = $this->lockedSchool();

        return Import::where('created_by', Auth::id())->where('kind', $this->kind)
            ->when($locked, fn ($q) => $q->where('organization_id', $locked));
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
