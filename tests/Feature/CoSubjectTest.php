<?php

namespace Tests\Feature;

use App\Http\Controllers\v1\AdminSyllabusController;
use App\Livewire\Admin\AddExam;
use App\Livewire\Admin\Standard as StandardPage;
use App\Livewire\Admin\Syllabus as SyllabusPage;
use App\Models\Student\Chapter;
use App\Models\Student\CoSubject;
use App\Models\Student\Section;
use App\Models\Student\Standard;
use App\Models\Student\Subject;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Hindi Vyakaran in Hindi (2026-12-25): a co-subject is part of its subject —
 * no subject of its own, so exams still date Hindi once — with a syllabus of
 * its own, listed "Hindi (Hindi Vyakaran)". Also the Classes page's address
 * (the browser's Back) and its header figures.
 */
class CoSubjectTest extends TestCase
{
    private int $org = 6;
    private Standard $class;
    private Section $a;
    private Section $b;
    private Subject $hindi;

    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'users' => ['name', 'email', 'role', 'organization_id'],
            'organizations' => ['name', 'education_board'],
            'standards' => ['organization_id', 'name', 'code', 'board', 'file_path', 'order'],
            'sections' => ['standard_id', 'organization_id', 'name', 'code', 'image', 'description'],
            'subjects' => ['organization_id', 'name', 'code', 'description', 'image', 'detail_image'],
            'standard_subjects' => ['standard_id', 'subject_id', 'organization_id', 'is_mandatory'],
            'section_subjects' => ['standard_id', 'section_id', 'subject_id', 'organization_id'],
            'chapters' => ['organization_id', 'standard_id', 'section_id', 'user_id', 'subject_id', 'name', 'description', 'is_published'],
            'topics' => ['organization_id', 'chapter_id', 'topic_name', 'order'],
            'teacher_time_tables' => ['subject_id', 'standard_id'],
            'teacher_assignments' => ['subject_id', 'standard_id'],
            'exam_syllabus_chapters' => ['organization_id', 'exam_id', 'standard_id', 'section_id', 'subject_id', 'chapter_id'],
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $t) use ($name, $columns) {
                $t->id();
                foreach ($columns as $c) {
                    str_ends_with($c, '_id') || $c === 'order' ? $t->unsignedBigInteger($c)->nullable() : $t->string($c)->nullable();
                }
                if (in_array($name, ['standards', 'sections', 'subjects'], true)) {
                    $t->boolean('is_active')->default(true);
                }
                if ($name === 'chapters') {
                    $t->integer('order')->default(0);
                }
                $t->timestamps();
            });
        }
        (require database_path('migrations/2026_12_25_210000_create_co_subjects_table.php'))->up();

        DB::table('organizations')->insert(['id' => $this->org, 'name' => 'School']);
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com']);
        $admin->id = 1;
        $admin->organization_id = $this->org;
        $admin->role = 'admin';
        $this->actingAs($admin);

        $this->class = Standard::create(['organization_id' => $this->org, 'name' => 'Class 5']);
        $this->a = Section::create(['standard_id' => $this->class->id, 'organization_id' => $this->org, 'name' => 'A']);
        $this->b = Section::create(['standard_id' => $this->class->id, 'organization_id' => $this->org, 'name' => 'B']);
        $this->hindi = Subject::create(['organization_id' => $this->org, 'name' => 'Hindi']);
        DB::table('standard_subjects')->insert(['standard_id' => $this->class->id, 'subject_id' => $this->hindi->id, 'is_mandatory' => 1]);
        DB::table('section_subjects')->insert(['standard_id' => $this->class->id, 'section_id' => $this->a->id, 'subject_id' => $this->hindi->id]);
    }

    private function vyakaran(): CoSubject
    {
        return CoSubject::create(['organization_id' => $this->org, 'subject_id' => $this->hindi->id, 'name' => 'Hindi Vyakaran']);
    }

    private function chapter(string $name, int $order, ?CoSubject $co = null): Chapter
    {
        return Chapter::create(['organization_id' => $this->org, 'standard_id' => $this->class->id, 'section_id' => 0,
            'subject_id' => $this->hindi->id, 'co_subject_id' => $co?->id, 'name' => $name, 'order' => $order]);
    }

    private function filled(): SyllabusPage|\Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test(SyllabusPage::class)->set('filterStandard', (string) $this->class->id);
    }

    public function test_a_subject_is_saved_with_its_co_subjects_and_no_new_subject(): void
    {
        $page = Livewire::test(StandardPage::class)->call('drillIntoSection', $this->a->id)->call('editSubject', $this->hindi->id)
            ->assertSet('coSubjects', [])
            ->call('addCoSubject')->call('addCoSubject')->set('coSubjects.0.name', '  Hindi   Vyakaran ')
            ->call('saveSubject')->assertHasNoErrors();

        $this->assertSame(1, Subject::count());                                       // an exam still has one Hindi to date
        $this->assertSame(['Hindi Vyakaran'], CoSubject::pluck('name')->all());       // the blank row is left out
        $this->assertStringContainsString('(Hindi Vyakaran)', $page->html());
        $page->call('onViewSubjectAdmin', $this->hindi->id)->assertSet('viewData.co-subjects', 'Hindi Vyakaran')->call('closeViewModal');

        // Renamed in place: the same co-subject, its syllabus kept.
        $id = CoSubject::value('id');
        $page->call('editSubject', $this->hindi->id)->assertSet('coSubjects', [['id' => $id, 'name' => 'Hindi Vyakaran']])
            ->set('coSubjects.0.name', 'Vyakaran')->call('saveSubject')->assertHasNoErrors();
        $this->assertSame([$id => 'Vyakaran'], CoSubject::pluck('name', 'id')->all());

        // Not the subject's own name, nor one twice.
        $page->call('editSubject', $this->hindi->id)->set('coSubjects.0.name', 'HINDI')->call('saveSubject')->assertHasErrors('coSubjects');
        $this->assertSame('Vyakaran', CoSubject::value('name'));
    }

    public function test_a_new_subject_takes_its_co_subjects_along(): void
    {
        Livewire::test(StandardPage::class)->call('openAddForm')->set('addType', 'subject')
            ->set('subjectName', 'English')->set('selectedStandardForSubject', $this->class->id)->set('selectedSectionsForSubject', [$this->a->id])
            ->call('addCoSubject')->set('coSubjects.0.name', 'Grammar')->call('saveSubject')->assertHasNoErrors();

        $english = Subject::where('name', 'English')->first();
        $this->assertSame(['Grammar'], $english->coSubjects->pluck('name')->all());
    }

    public function test_one_with_chapters_is_not_removed_and_goes_with_its_subject(): void
    {
        $co = $this->vyakaran();
        $this->chapter('Sandhi', 1, $co);

        $page = Livewire::test(StandardPage::class)->call('drillIntoSection', $this->a->id)->call('editSubject', $this->hindi->id)
            ->call('removeCoSubject', 0)->call('saveSubject')->assertHasErrors('coSubjects');
        $this->assertSame(1, CoSubject::count());

        Chapter::query()->delete();
        $page->call('saveSubject')->assertHasNoErrors();
        $this->assertSame(0, CoSubject::count());

        $this->vyakaran();
        $page->call('performDeleteSubject', $this->hindi->id);
        $this->assertSame([0, 0], [Subject::count(), CoSubject::count()]);
    }

    public function test_each_has_its_own_syllabus(): void
    {
        $co = $this->vyakaran();
        $this->chapter('Eidgah', 1);
        $key = "{$this->hindi->id}-{$co->id}";

        $page = $this->filled();
        $this->assertStringContainsString('<option value="' . $key . '">Hindi (Hindi Vyakaran)</option>', $page->html());

        // The co-subject alone: empty, then a chapter of its own.
        $page->set('filterSubject', $key)->assertDontSee('Eidgah')->call('onManageChapters', $key)->assertSet('chapterRows', [])
            ->call('addChapterRow')->set('chapterRows.0.name', 'Sandhi')->call('onSaveChapters')->assertSee('Sandhi')->assertDontSee('Eidgah');
        $this->assertSame([$this->hindi->id, $co->id], [(int) Chapter::where('name', 'Sandhi')->value('subject_id'), (int) Chapter::where('name', 'Sandhi')->value('co_subject_id')]);

        // The main subject: its own chapters, and the co-subject's in a card below; editing lists only its own.
        $page->set('filterSubject', (string) $this->hindi->id)->assertSeeInOrder(['Eidgah', 'Hindi (Hindi Vyakaran)', 'Sandhi']);
        $page->call('onManageChapters', $this->hindi->id);
        $this->assertSame(['Eidgah'], array_column($page->get('chapterRows'), 'name'));

        // Another subject's co-subject is not taken.
        $page->set('chapterSubjectId', $this->hindi->id . '-999')->call('addChapterRow')->set('chapterRows.0.name', 'X')->call('onSaveChapters');
        $this->assertSame(0, Chapter::where('name', 'X')->count());
    }

    public function test_the_whole_subject_lists_them_labelled_and_the_app_saves_the_plain_name(): void
    {
        $co = $this->vyakaran();
        $this->chapter('Eidgah', 2);
        $sandhi = $this->chapter('Sandhi', 1, $co);

        // The app: the main subject's first, then the co-subject's.
        $api = fn ($r) => json_decode($r->getContent(), true);
        $out = $api(app(AdminSyllabusController::class)->outline(new Request(['standard_id' => $this->class->id, 'subject_id' => $this->hindi->id])));
        $this->assertSame(['Eidgah', 'Sandhi (Hindi Vyakaran)'], array_column($out['data']['chapters'], 'name'));

        app(AdminSyllabusController::class)->saveChapterSet(new Request(['standard_id' => $this->class->id, 'subject_id' => $this->hindi->id,
            'rows' => [['id' => $sandhi->id, 'name' => 'Sandhi 1 (Hindi Vyakaran)', 'order' => 1]]]));
        $this->assertSame(['Sandhi 1', $co->id], [$sandhi->fresh()->name, (int) $sandhi->fresh()->co_subject_id]);
    }

    public function test_the_address_names_the_open_list_and_back_returns_to_it(): void
    {
        $page = Livewire::test(StandardPage::class)->assertSet('open', '');
        $page->call('openClass', $this->class->id)->assertSet('open', 'class-' . $this->class->id)
            ->call('drillIntoSection', $this->a->id)->assertSet('open', 'section-' . $this->a->id);

        // The browser's Back, step by step; and an address opened afresh.
        $page->set('open', 'class-' . $this->class->id)->assertSet('activeTab', 'section')->assertSet('filterStandard', $this->class->id)
            ->set('open', '')->assertSet('activeTab', 'standard')->assertSee('Class 5');
        Livewire::withQueryParams(['open' => 'section-' . $this->a->id])->test(StandardPage::class)->assertSet('activeTab', 'subject')->assertSee('Hindi');
        Livewire::withQueryParams(['open' => 'section-999'])->test(StandardPage::class)->assertSet('activeTab', 'standard')->assertSet('open', '');
    }

    public function test_the_header_counts_classes_and_sections(): void
    {
        Standard::create(['organization_id' => $this->org, 'name' => 'Class 6']);
        Standard::create(['organization_id' => 99, 'name' => 'Elsewhere']);
        $text = preg_replace('/\s+/', ' ', strip_tags(Livewire::test(StandardPage::class)->html()));
        $this->assertStringContainsString('Classes: 2 Sections: 2 Avg sections / class:', $text);
        $this->assertMatchesRegularExpression('/Avg \/ class: 1 /', $text);
    }
}
