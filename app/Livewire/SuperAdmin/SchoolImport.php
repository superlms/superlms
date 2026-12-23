<?php

namespace App\Livewire\SuperAdmin;

use App\Exports\ImportSheetExport;
use App\Models\Organization;
use App\Services\Gemini\GeminiException;
use App\Support\Import\ClassCreator;
use App\Support\Import\ClassMatcher;
use App\Support\Import\ImportAssistant;
use App\Support\Import\ImportException;
use App\Support\Import\ImportFields;
use App\Support\Import\TypedList;
use App\Support\SchoolTools;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use WireUi\Traits\WireUiActions;

/**
 * Super Admin → Schools → a school → Other → Import (when ticked there): what
 * goes into this school, in four chips —
 *
 *   Super LMS AI  what is written to it ("Classes 1 to 12 with sections A and B")
 *                 made into lists of classes, students and teachers (ImportAssistant),
 *                 each sent on to its own check screen below; it adds nothing itself
 *   Classes       classes and sections from a file, typed in, or from the AI: checked,
 *                 corrected and only then added (ClassCreator)
 *   Students      the Students import (App\Livewire\SuperAdmin\DataImport) for this school
 *   Teachers      the Teachers import, the same
 *
 * Nothing is ever deleted or changed here: a class the school has only gets the
 * sections it lacks, and a person already in the school is not added again.
 */
class SchoolImport extends Component
{
    use WireUiActions, WithFileUploads;

    public const TABS = ['ai' => 'Super LMS AI', 'classes' => 'Classes', 'students' => 'Students', 'teachers' => 'Teachers'];

    #[Locked]
    public int $orgId = 0;

    public string $tab = 'ai';

    // ─── Super LMS AI ────────────────────────────────────────────────────
    public string $ask = '';

    /** What the AI prepared last: its reply and how many of each, with the imports made for the people. */
    #[Locked]
    public ?array $prepared = null;

    /** Students / Teachers: the import (prepared by the AI) their chip opens on. */
    #[Locked]
    public array $open = [];

    // ─── Classes ─────────────────────────────────────────────────────────
    /** @var list<array{name: string, sections: string, skip: bool}> */
    public array $classRows = [];

    public $classFile = null;

    /** Where the rows came from: a file's name, "Super LMS AI", or '' (typed). */
    #[Locked]
    public string $classSource = '';

    public function mount(int $orgId): void
    {
        $user   = Auth::user();
        $locked = $user && method_exists($user, 'isSubSuperAdmin') && $user->isSubSuperAdmin() ? $user->allowedOrganizationId() : null;
        abort_if(($locked && (int) $locked !== $orgId) || !Organization::whereKey($orgId)->exists(), 403);

        $this->orgId = $orgId;
    }

    /** The school, while its Import is on (Other tab); else null, and why. */
    private function org(): ?Organization
    {
        if (!SchoolTools::importOn($this->orgId)) {
            $this->notification()->error('Import is turned off for this school.', 'Tick Import in the Other tab to use it.');
            return null;
        }

        return Organization::find($this->orgId);
    }

    public function showTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
        }
    }

    // ─── Super LMS AI ────────────────────────────────────────────────────

    public function prepare(): void
    {
        $this->ask = trim($this->ask);
        $this->validate(['ask' => 'required|string|max:' . ImportAssistant::MAX_ASK], [
            'ask.required' => 'Write what to add.',
            'ask.max'      => 'Please keep it under ' . number_format(ImportAssistant::MAX_ASK) . ' letters, or upload the list as a file.',
        ]);

        $org = $this->org();
        if (!$org) {
            return;
        }
        if (!ImportAssistant::configured()) {
            $this->addError('ask', 'Super LMS AI is not set up. Use Classes, Students or Teachers to add from a file.');
            return;
        }

        // A burst guard, per person: each question is a call to the AI.
        $key = 'school-import-ai:' . Auth::id();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('ask', 'Please wait a minute before asking again.');
            return;
        }
        RateLimiter::hit($key, 60);

        try {
            $plan = ImportAssistant::plan($org, $this->ask);
        } catch (ImportException $e) {
            $this->addError('ask', $e->getMessage());
            return;
        } catch (GeminiException $e) {
            Log::info('school import: AI busy', ['status' => $e->status, 'org' => $org->id]);
            $this->addError('ask', 'Super LMS AI is busy right now. Please try again in a minute.');
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError('ask', 'Super LMS AI could not be reached. Please try again.');
            return;
        }

        $made = [
            'ask'      => Str::limit($this->ask, 300),
            'reply'    => $plan['reply'],
            'classes'  => count($plan['classes']),
            'students' => count($plan['students']),
            'teachers' => count($plan['teachers']),
        ];

        if ($plan['classes']) {
            $this->classRows   = array_map(fn ($c) => ['name' => $c['name'], 'sections' => $c['sections'], 'skip' => false], $plan['classes']);
            $this->classSource = 'Super LMS AI';
        }
        foreach ([ImportFields::STUDENTS, ImportFields::TEACHERS] as $kind) {
            if ($plan[$kind]) {
                $this->open[$kind] = TypedList::create($org, $kind, $plan[$kind])->id;
            }
        }

        $this->prepared = $made;
        $this->resetErrorBag('ask');
    }

    /** Away with the AI's answer and the question (the lists it sent on stay where they went). */
    public function newQuestion(): void
    {
        $this->reset('ask', 'prepared');
        $this->resetErrorBag('ask');
    }

    // ─── Classes ─────────────────────────────────────────────────────────

    /** The rows as they came from the browser, made plain: a name, sections and Leave out. */
    private function rows(): array
    {
        return array_values(array_map(fn ($r) => [
            'name'     => is_array($r) && is_scalar($r['name'] ?? null) ? mb_substr((string) $r['name'], 0, 255) : '',
            'sections' => is_array($r) && is_scalar($r['sections'] ?? null) ? mb_substr((string) $r['sections'], 0, 500) : '',
            'skip'     => is_array($r) && !empty($r['skip']),
        ], array_slice(array_values($this->classRows), 0, ClassCreator::MAX_ROWS)));
    }

    public function updatedClassFile(): void
    {
        $this->resetErrorBag('classFile');
        $file            = $this->classFile;
        $this->classFile = null;
        if (!$file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
            return;
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            $this->addError('classFile', 'The file must be 5 MB or smaller.');
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'classes');
        try {
            // Uploads wait on S3; the reader needs a file of its own.
            file_put_contents($path, $file->get());
            $rows = ClassCreator::fromFile($path);
        } catch (ImportException $e) {
            $this->addError('classFile', $e->getMessage());
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError('classFile', 'This file could not be read. Please save it again as .xlsx and upload that.');
            return;
        } finally {
            @unlink($path);
        }

        $this->classRows   = array_map(fn ($r) => $r + ['skip' => false], $rows);
        $this->classSource = Str::limit((string) $file->getClientOriginalName(), 120, '');
    }

    public function addClassRow(): void
    {
        $rows = $this->rows();
        if (count($rows) < ClassCreator::MAX_ROWS) {
            $rows[] = ['name' => '', 'sections' => '', 'skip' => false];
        }
        $this->classRows = $rows;
    }

    public function removeClassRow(int $i): void
    {
        $rows = $this->rows();
        unset($rows[$i]);
        $this->classRows = array_values($rows);
    }

    public function toggleClassSkip(int $i): void
    {
        $rows = $this->rows();
        if (isset($rows[$i])) {
            $rows[$i]['skip'] = !$rows[$i]['skip'];
        }
        $this->classRows = $rows;
    }

    public function clearClasses(): void
    {
        $this->reset('classRows', 'classSource', 'classFile');
        $this->resetErrorBag('classFile');
    }

    /** Adds the classes and sections the rows hold that the school does not have; the rows still to correct stay. */
    public function addClasses(): void
    {
        $org = $this->org();
        if (!$org) {
            return;
        }

        $rows    = $this->rows();
        $creator = new ClassCreator((int) $org->id);
        $checked = $creator->check($rows);
        if (ClassCreator::counts($checked) === ['classes' => 0, 'sections' => 0]) {
            $this->notification()->error('Nothing to add', 'Correct the rows marked in red, or add a class the school does not have.');
            return;
        }

        try {
            $added = $creator->add($rows);
        } catch (\Throwable $e) {
            report($e);
            $this->notification()->error('The classes could not be added', 'Nothing was added. Please try again.');
            return;
        }

        // What was added (or was there) leaves the list; what is to correct, or left out, stays.
        $this->classRows = array_values(array_filter($rows, fn ($r, $i) => in_array($checked[$i]['status'] ?? '', ['error', 'skipped'], true), ARRAY_FILTER_USE_BOTH));
        if (!$this->classRows) {
            $this->classSource = '';
        }

        $this->notification()->success(
            'Added to ' . $org->name,
            $added['classes'] . ' ' . Str::plural('class', $added['classes']) . ' and ' . $added['sections'] . ' ' . Str::plural('section', $added['sections']) . '.'
        );
    }

    /** The empty file a school fills in for its classes, with how to write the sections. */
    public function exportClassSample()
    {
        $xlsx = Excel::raw(new ImportSheetExport([[
            'title'    => 'Classes',
            'headings' => ['Class', 'Sections'],
            'rows'     => [['Nursery', 'A'], ['Class 1', 'A, B'], ['Class 2', 'A-C']],
            'fill'     => true,
        ]]), \Maatwebsite\Excel\Excel::XLSX);

        return response()->streamDownload(function () use ($xlsx) {
            echo $xlsx;
        }, 'superlms-classes-sample.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function render()
    {
        $rows    = $this->rows();
        $checked = $rows ? (new ClassCreator($this->orgId))->check($rows) : [];

        return view('livewire.super-admin.school-import', [
            'school'    => Organization::find($this->orgId, ['id', 'name']),
            'aiReady'   => ImportAssistant::configured(),
            'rows'      => $rows,
            'checked'   => $checked,
            'toAdd'     => ClassCreator::counts($checked),
            'toFix'     => collect($checked)->where('status', 'error')->count(),
            'existing'  => (new ClassMatcher($this->orgId))->classes(),
        ]);
    }
}
