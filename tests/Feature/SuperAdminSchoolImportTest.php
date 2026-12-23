<?php

namespace Tests\Feature;

use App\Livewire\SuperAdmin\DataImport as Screen;
use App\Livewire\SuperAdmin\SchoolImport;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\DataImport;
use App\Models\User;
use App\Support\Import\ClassCreator;
use App\Support\Import\ImportAssistant;
use App\Support\Import\ImportException;
use App\Support\Import\ImportFields;
use App\Support\SchoolTools;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Super Admin → Schools → a school → Other → Import (once ticked there):
 * classes and sections, students and teachers into this school — from a file,
 * typed in, or prepared by Super LMS AI from what is written to it — each
 * checked and corrected on screen and only then added.
 */
class SuperAdminSchoolImportTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('i', 32)), 'hashing.bcrypt.rounds' => 4, 'cache.default' => 'array']);
        $this->travelTo('2026-12-23 12:00:00');
        Storage::fake('s3');
        Http::fake();
        Queue::fake();
        DB::connection()->getPdo()->sqliteCreateFunction('RIGHT', fn ($s, $n) => substr((string) $s, -$n), 2);

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('school_code')->nullable(); $t->string('education_board')->nullable(); $t->timestamps();
        });
        Schema::create('school_infos', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'mobile_number', 'password', 'image', 'role', 'gender', 'username'] as $c) {
                $t->string($c)->nullable();
            }
            $t->string('email');
            $t->text('password_plain')->nullable();
            $t->text('permissions')->nullable();
            $t->unsignedBigInteger('allowed_organization_id')->nullable();
            $t->date('dob')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('organization_id')->nullable();
            $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->string('code')->nullable();
            $t->string('board')->nullable(); $t->integer('order')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('standard_id'); $t->string('name');
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('student_details', function (Blueprint $t) {
            $t->id();
            foreach (['user_id', 'organization_id', 'standard_id', 'section_id'] as $c) {
                $t->unsignedBigInteger($c)->nullable();
            }
            foreach (['full_name', 'father_name', 'mother_name', 'email', 'gender', 'religion', 'local_address', 'permanent_address', 'city', 'state',
                      'pincode', 'admission_no', 'roll_no', 'board', 'aadhar_no', 'phone', 'image', 'appar_id', 'pen_no', 'registration_number'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('dob')->nullable();
            $t->date('date_of_admission')->nullable();
            $t->boolean('transportation_required')->default(false);
            $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('organization_id')->nullable();
            foreach (['employee_id', 'qualification', 'phone', 'address', 'city', 'state', 'pincode', 'emergency_contact'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('date_of_joining')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2026_05_27_000001_create_module_organization_table.php'))->up();
        (require database_path('migrations/2026_12_21_220000_create_data_imports_tables.php'))->up();

        DB::table('organizations')->insert([
            ['id' => 4, 'name' => 'Doon School', 'school_code' => 'TDS', 'education_board' => 'CBSE'],
            ['id' => 5, 'name' => 'Sunrise Academy', 'school_code' => 'SA', 'education_board' => 'ICSE'],
        ]);
        DB::table('standards')->insert([
            ['id' => 6, 'organization_id' => 4, 'name' => 'Class 6', 'code' => '06', 'board' => 'CBSE', 'order' => 6],
            ['id' => 7, 'organization_id' => 4, 'name' => 'Class 7', 'code' => '07', 'board' => 'CBSE', 'order' => 7],
            ['id' => 8, 'organization_id' => 4, 'name' => 'LKG', 'code' => 'L', 'board' => 'CBSE', 'order' => 1],
            ['id' => 50, 'organization_id' => 5, 'name' => 'Class 6', 'code' => '06', 'board' => 'ICSE', 'order' => 6],
        ]);
        DB::table('sections')->insert([
            ['id' => 61, 'standard_id' => 6, 'name' => 'A'], ['id' => 62, 'standard_id' => 6, 'name' => 'Section B'],
            ['id' => 71, 'standard_id' => 7, 'name' => 'A'], ['id' => 81, 'standard_id' => 8, 'name' => 'A'],
            ['id' => 501, 'standard_id' => 50, 'name' => 'A'],
        ]);
        User::forceCreate(['id' => 900, 'name' => 'Super', 'email' => 'super@example.com', 'role' => 'super-admin']);
        $this->actingAs(User::find(900));
    }

    protected function tearDown(): void
    {
        array_map(fn ($f) => @unlink($f), $this->files);
        parent::tearDown();
    }

    private function importOn(int $org = 4): void
    {
        SchoolTools::setFlag($org, 'import', true);
    }

    private function xlsx(array $rows): string
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'cls');
        (new Xlsx($book))->save($path);

        return $path;
    }

    /** Gemini answering once with this JSON. */
    private function gemini(array $answer, string $finish = 'STOP'): void
    {
        config(['gemini.api_key' => 'test-key', 'gemini.base_url' => 'https://gemini.test/v1beta', 'gemini.enabled' => true,
                'gemini.model' => 'lite', 'gemini.fallback_models' => '', 'gemini.import_models' => 'flash']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['gemini.test/*' => Http::response(['candidates' => [[
            'finishReason' => $finish,
            'content'      => ['parts' => [['text' => json_encode($answer)]]],
        ]]])]);
    }

    /** A person's cells in the order the AI is told to give them. */
    private function cells(string $kind, array $by): array
    {
        return array_map(fn ($field) => (string) ($by[$field] ?? ''), array_keys(ImportFields::for($kind)));
    }

    // ─── Classes ─────────────────────────────────────────────────────────

    public function test_sections_are_read_as_schools_write_them(): void
    {
        foreach ([
            'A, B, C'          => ['A', 'B', 'C'],
            'A/B'              => ['A', 'B'],
            'A B C'            => ['A', 'B', 'C'],
            'A-D'              => ['A', 'B', 'C', 'D'],
            'a to c'           => ['A', 'B', 'C'],
            'Section A and B'  => ['A', 'B'],
            'Rose; Lily'       => ['Rose', 'Lily'],
            'Science A'        => ['Science A'],
            'A, a, B'          => ['A', 'B'],
            ''                 => [],
        ] as $text => $sections) {
            $this->assertSame($sections, ClassCreator::sections($text), (string) $text);
        }
    }

    public function test_a_file_s_classes_are_found_put_together_and_checked(): void
    {
        $path = $this->xlsx([
            ['DOON SCHOOL — CLASSES 2027-28'],
            ['S.No', 'Class', 'Section'],
            [1, 'Class 6', 'A'],
            [2, 'Class 6', 'B'],
            [3, 'Class 8', 'A, B'],
            [4, 'LKG', ''],
            [5, 'class 7', 'A-C'],
        ]);

        $rows = ClassCreator::fromFile($path);
        $this->assertSame([
            ['name' => 'Class 6', 'sections' => 'A, B'],
            ['name' => 'Class 8', 'sections' => 'A, B'],
            ['name' => 'LKG', 'sections' => ''],
            ['name' => 'class 7', 'sections' => 'A, B, C'],
        ], $rows);

        $checked = (new ClassCreator(4))->check([...$rows, ['name' => 'Class 8', 'sections' => 'C'], ['name' => '', 'sections' => 'A'], ['name' => 'Class 9', 'sections' => 'A', 'skip' => true]]);
        $this->assertSame(['there', 'new', 'there', 'more', 'error', 'error', 'skipped'], array_column($checked, 'status'));
        // Section B is the school's "Section B"; Class 7 keeps its name and gets B and C.
        $this->assertSame(['Class 7', 7, ['B', 'C']], [$checked[3]['name'], $checked[3]['class_id'], $checked[3]['add']]);
        $this->assertSame('Already in the list above (row 2).', $checked[4]['note']);
        $this->assertSame('Write the class name.', $checked[5]['note']);
        $this->assertSame(['classes' => 1, 'sections' => 4], ClassCreator::counts($checked));

        // Not a list of classes: said so.
        $this->expectException(ImportException::class);
        ClassCreator::fromFile($this->xlsx([['', 'Mobile'], ['', '9876543210']]));
    }

    public function test_classes_are_added_as_the_add_class_form_adds_them_and_nothing_else_changes(): void
    {
        $this->importOn();
        $page = Livewire::test(SchoolImport::class, ['orgId' => 4])
            ->call('showTab', 'classes')
            ->set('classRows', [
                ['name' => 'Class 8', 'sections' => 'A, B', 'skip' => false],
                ['name' => 'Class 7', 'sections' => 'A, B', 'skip' => false],
                ['name' => 'Class 6', 'sections' => 'A', 'skip' => false],
                ['name' => '', 'sections' => 'C', 'skip' => false],
            ]);

        $html = html_entity_decode($page->html(), ENT_QUOTES);
        $this->assertSame(1, substr_count($html, 'data-class-row="new"'));
        $this->assertSame(1, substr_count($html, 'data-class-row="more"'));
        $this->assertSame(1, substr_count($html, 'data-class-row="there"'));
        $this->assertSame(1, substr_count($html, 'data-class-row="error"'));
        $this->assertStringContainsString('wire:confirm="Add 1 class and 3 sections to Doon School?"', $html);

        $page->call('addClasses');

        $class8 = DB::table('standards')->where('organization_id', 4)->where('name', 'Class 8')->first();
        // The next code and order, the school's board, as Add Class gives them.
        $this->assertSame(['08', 'CBSE', 8, 1], [$class8->code, $class8->board, (int) $class8->order, (int) $class8->is_active]);
        $this->assertSame(['A', 'B'], DB::table('sections')->where('standard_id', $class8->id)->orderBy('id')->pluck('name')->all());
        $this->assertSame(['A', 'B'], DB::table('sections')->where('standard_id', 7)->orderBy('id')->pluck('name')->all());
        $this->assertSame(['A', 'Section B'], DB::table('sections')->where('standard_id', 6)->orderBy('id')->pluck('name')->all());
        $this->assertSame(3, DB::table('sections')->where('organization_id', 4)->count(), 'the new sections carry the school');
        $this->assertSame(1, DB::table('standards')->where('organization_id', 5)->count(), 'the other school untouched');

        // What was added left the list; the row to correct stayed.
        $page->assertSet('classRows', [['name' => '', 'sections' => 'C', 'skip' => false]]);

        // Asked again: nothing twice.
        $page->set('classRows', [['name' => 'Class 8', 'sections' => 'A, B', 'skip' => false]])->call('addClasses');
        $this->assertSame(1, DB::table('standards')->where('name', 'Class 8')->count());
        $this->assertSame(2, DB::table('sections')->where('standard_id', $class8->id)->count());
    }

    public function test_a_class_file_is_uploaded_and_shown_to_check(): void
    {
        $this->importOn();
        $path = $this->xlsx([['Class', 'Sections'], ['Class 9', 'A to B']]);

        Livewire::test(SchoolImport::class, ['orgId' => 4])
            ->set('classFile', UploadedFile::fake()->createWithContent('classes.xlsx', file_get_contents($path)))
            ->assertHasNoErrors()
            ->assertSet('classRows', [['name' => 'Class 9', 'sections' => 'A, B', 'skip' => false]])
            ->assertSet('classSource', 'classes.xlsx')
            ->set('classFile', UploadedFile::fake()->createWithContent('notes.xlsx', file_get_contents($this->xlsx([['', 'Mobile'], ['', '9876543210']]))))
            ->assertHasErrors('classFile');

        $this->assertSame(0, DB::table('standards')->where('name', 'Class 9')->count(), 'nothing added by reading');
    }

    public function test_with_import_off_nothing_is_added_or_asked(): void
    {
        $this->gemini(['reply' => 'x', 'classes' => [['name' => 'Class 9', 'sections' => ['A']]], 'students' => [], 'teachers' => []]);

        Livewire::test(SchoolImport::class, ['orgId' => 4])
            ->set('classRows', [['name' => 'Class 9', 'sections' => 'A', 'skip' => false]])
            ->call('addClasses')
            ->set('ask', 'Add Class 9 with section A')
            ->call('prepare')
            ->assertSet('prepared', null);

        $this->assertSame(0, DB::table('standards')->where('name', 'Class 9')->count());
        Http::assertNothingSent();
    }

    public function test_a_sub_super_admin_keeps_to_their_school(): void
    {
        $sub = User::forceCreate(['name' => 'Sub', 'email' => 'sub@example.com', 'role' => 'sub-super-admin', 'allowed_organization_id' => 5,
                                  'permissions' => json_encode(['super-admin.schools'])]);
        $this->actingAs($sub);

        Livewire::test(SchoolImport::class, ['orgId' => 4])->assertForbidden();
        Livewire::test(Screen::class, ['kind' => 'students', 'school' => 4])->assertForbidden();
    }

    // ─── Super LMS AI ────────────────────────────────────────────────────

    public function test_super_lms_ai_prepares_the_lists_and_adds_nobody(): void
    {
        $this->importOn();
        $this->gemini([
            'reply'    => 'I prepared 2 classes and 1 student. Check them on the next screen.',
            'classes'  => [['name' => 'Class 9', 'sections' => ['A', 'B']], ['name' => 'Class 10', 'sections' => []]],
            'students' => [$this->cells(ImportFields::STUDENTS, [
                'name' => 'Aarav Sharma', 'father_name' => 'Rakesh Sharma', 'class' => 'Class 6', 'section' => 'A',
                'dob' => '15/08/2014', 'gender' => 'Male', 'mobile' => '9876543210',
            ])],
            'teachers' => [],
        ]);

        $page = Livewire::test(SchoolImport::class, ['orgId' => 4])
            ->set('ask', 'Add Class 9 with A and B, and Class 10. Also the student Aarav Sharma, father Rakesh Sharma, Class 6 A, born 15/08/2014, male, 9876543210.')
            ->call('prepare')
            ->assertHasNoErrors()
            ->assertSet('classSource', 'Super LMS AI')
            ->assertSet('classRows', [
                ['name' => 'Class 9', 'sections' => 'A, B', 'skip' => false],
                ['name' => 'Class 10', 'sections' => '', 'skip' => false],
            ])
            ->assertSee('I prepared 2 classes and 1 student.');
        $this->assertStringContainsString('data-si-prepared', $page->html());
        $this->assertStringContainsString('data-si-go="students"', $page->html());

        // What the AI was told: this school, its classes, never to make anything up.
        Http::assertSent(function ($request) {
            $system = (string) data_get($request->data(), 'systemInstruction.parts.0.text');

            return str_contains($system, '"Doon School"') && str_contains($system, 'Class 6 (A, Section B)')
                && str_contains($system, 'Never make up a person');
        });

        // Nobody and nothing is added yet: the student waits, checked, on the Students screen.
        $this->assertSame(0, StudentDetail::count());
        $this->assertSame(0, DB::table('standards')->where('name', 'Class 9')->count());
        $import = DataImport::findOrFail($page->get('open')['students']);
        $this->assertSame([4, 'students', 'ask'], [(int) $import->organization_id, $import->kind, $import->option('source')]);
        $row = $import->rows()->first();
        $this->assertSame(['ready', 6, 61, '2014-08-15'], [$row->status, $row->data['standard_id'], $row->data['section_id'], $row->data['dob']]);

        Livewire::test(Screen::class, ['kind' => 'students', 'school' => 4, 'open' => $import->id])
            ->assertSet('importId', $import->id)
            ->assertSee('Prepared by Super LMS AI from what was written to it.')
            ->assertSeeText('Import 1 student');
    }

    public function test_what_the_ai_answers_is_taken_carefully(): void
    {
        $answer = ImportAssistant::answer(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => "```json\n" . json_encode([
            'reply'    => 'Done',
            'classes'  => [['name' => '  Class   11 ', 'sections' => ['A', '', ['x']]], ['name' => ''], 'junk'],
            'students' => [['Aarav', '', ['x'], 'Class 6', 'A', '15/08/2014', 'Male', '9876543210', 'extra', 'cells', 'beyond', 'the', 'headings', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10'], ['', '']],
            'teachers' => 'not a list',
        ]) . "\n```"]]]]]]);

        $this->assertSame([['name' => 'Class 11', 'sections' => 'A']], $answer['classes']);
        $this->assertCount(1, $answer['students']);
        $this->assertCount(count(ImportFields::for(ImportFields::STUDENTS)), $answer['students'][0]);
        $this->assertSame(['Aarav', '', ''], array_slice($answer['students'][0], 0, 3));
        $this->assertSame([], $answer['teachers']);

        foreach ([
            ['promptFeedback' => ['blockReason' => 'SAFETY']],
            ['candidates' => [['finishReason' => 'MAX_TOKENS', 'content' => ['parts' => [['text' => '{']]]]]],
            ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'Sorry, no.']]]]]],
        ] as $response) {
            try {
                ImportAssistant::answer($response);
                $this->fail('taken: ' . json_encode($response));
            } catch (ImportException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_unclear_or_too_long_question_is_said_and_costs_nothing(): void
    {
        $this->importOn();
        $this->gemini(['reply' => 'x', 'classes' => [], 'students' => [], 'teachers' => []], 'MAX_TOKENS');

        Livewire::test(SchoolImport::class, ['orgId' => 4])
            ->set('ask', '   ')->call('prepare')->assertHasErrors(['ask' => 'required'])
            ->set('ask', str_repeat('a', ImportAssistant::MAX_ASK + 1))->call('prepare')->assertHasErrors(['ask' => 'max'])
            ->set('ask', 'Add every student of Class 1 to 12')->call('prepare')->assertHasErrors('ask')
            ->assertSee('That is too much at once.')
            ->assertSet('prepared', null);
        $this->assertSame(0, DataImport::count());
    }

    // ─── Students and teachers, on the school's page ─────────────────────

    public function test_the_students_import_on_the_school_s_page_keeps_to_it_and_to_import_being_on(): void
    {
        $csv = "Student Name,Father's Name,Class,Section,Date of Birth,Gender,Mobile\nAarav Sharma,Rakesh Sharma,Class 6,A,15/08/2014,Male,9876543210\n";

        // Off: read refused.
        Livewire::test(Screen::class, ['kind' => 'students', 'school' => 4])
            ->set('file', UploadedFile::fake()->createWithContent('list.csv', $csv))
            ->call('read')->assertHasErrors('file');
        $this->assertSame(0, DataImport::count());

        // On: no school to pick; the school is this one whatever is sent.
        $this->importOn();
        $page = Livewire::test(Screen::class, ['kind' => 'students', 'school' => 4]);
        $html = $page->html();
        $this->assertStringContainsString('data-import-embedded', $html);
        $this->assertStringNotContainsString('wire:model.live="orgId"', $html);
        $page->set('orgId', '5')
            ->set('file', UploadedFile::fake()->createWithContent('list.csv', $csv))
            ->call('read')->assertHasNoErrors();
        $this->assertSame([4], DataImport::pluck('organization_id')->map(fn ($v) => (int) $v)->all());

        // Another school's import is not opened here, nor listed.
        $theirs = DataImport::create(['organization_id' => 5, 'created_by' => 900, 'kind' => 'students', 'file_name' => 'theirs.csv',
                                      'columns' => ['Name'], 'mapping' => [], 'options' => []]);
        Livewire::test(Screen::class, ['kind' => 'students', 'school' => 4, 'open' => $theirs->id])
            ->assertSet('importId', null)->assertDontSee('theirs.csv');

        // Turned off meanwhile: Import refused, nobody added.
        $page->set('active', '1');
        SchoolTools::setFlag(4, 'import', false);
        $page->call('start');
        Queue::assertNothingPushed();
    }

    public function test_the_students_and_teachers_lists_have_no_import_of_their_own_now(): void
    {
        $this->assertFalse(method_exists(\App\Livewire\SuperAdmin\Student::class, 'openImport'));
        $this->assertFalse(method_exists(\App\Livewire\SuperAdmin\Teacher::class, 'openImport'));
    }
}
