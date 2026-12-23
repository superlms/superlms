<?php

namespace Tests\Feature;

use App\Exports\ImportSheetExport;
use App\Jobs\ReadImportDocument;
use App\Jobs\RunDataImport;
use App\Jobs\SendImportWelcomes;
use App\Livewire\SuperAdmin\DataImport as Screen;
use App\Livewire\SuperAdmin\Student;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\DataImport;
use App\Models\SuperAdmin\DataImportRow;
use App\Models\Teacher\TeacherDetail;
use App\Models\User;
use App\Support\Import\ClassMatcher;
use App\Support\Import\Clean;
use App\Support\Import\DocumentReader;
use App\Support\Import\ImportException;
use App\Support\Import\ImportFields;
use App\Support\Import\SheetReader;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Super Admin → Students / Teachers → Import: a school's own Excel list is
 * read, checked and corrected on screen, and only then added — each person as
 * the Add forms add them, once, with no message sent unless it is asked for.
 */
class SuperAdminDataImportTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('p', 32)), 'hashing.bcrypt.rounds' => 4, 'cache.default' => 'array']);
        $this->travelTo('2026-12-21 12:00:00');
        Storage::fake('s3');
        Http::fake();
        Queue::fake();

        // The admission number's SQL is MySQL's.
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
            $t->string('email');                       // not nullable, as in production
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
            $t->string('board')->nullable(); $t->integer('order')->nullable(); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('standard_id'); $t->string('name'); $t->timestamps();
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
        (require database_path('migrations/2026_12_21_220000_create_data_imports_tables.php'))->up();

        DB::table('organizations')->insert([
            ['id' => 4, 'name' => 'Doon School', 'school_code' => 'TDS', 'education_board' => 'CBSE'],
            ['id' => 5, 'name' => 'Sunrise Academy', 'school_code' => 'SA', 'education_board' => 'CBSE'],
        ]);
        DB::table('standards')->insert([
            ['id' => 6, 'organization_id' => 4, 'name' => 'Class 6', 'code' => '06', 'board' => 'CBSE', 'order' => 6],
            ['id' => 7, 'organization_id' => 4, 'name' => 'Class 7', 'code' => '07', 'board' => 'CBSE', 'order' => 7],
            ['id' => 8, 'organization_id' => 4, 'name' => 'LKG', 'code' => 'L', 'board' => 'CBSE', 'order' => 1],
            ['id' => 11, 'organization_id' => 4, 'name' => 'Class 11 Science', 'code' => '11', 'board' => 'CBSE', 'order' => 11],
            ['id' => 50, 'organization_id' => 5, 'name' => 'Class 6', 'code' => '06', 'board' => 'CBSE', 'order' => 6],
        ]);
        DB::table('sections')->insert([
            ['id' => 61, 'standard_id' => 6, 'name' => 'A'], ['id' => 62, 'standard_id' => 6, 'name' => 'Section B'],
            ['id' => 71, 'standard_id' => 7, 'name' => 'A'], ['id' => 81, 'standard_id' => 8, 'name' => 'A'],
            ['id' => 111, 'standard_id' => 11, 'name' => 'A'], ['id' => 501, 'standard_id' => 50, 'name' => 'A'],
        ]);
        User::forceCreate(['id' => 900, 'name' => 'Super', 'email' => 'super@example.com', 'role' => 'super-admin']);
        $this->actingAs(User::find(900));
    }

    protected function tearDown(): void
    {
        array_map(fn ($f) => @unlink($f), $this->files);
        parent::tearDown();
    }

    // ─── Files ───────────────────────────────────────────────────────────

    /** @param array<string, list<list<mixed>>> $sheets */
    private function xlsx(array $sheets): string
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($sheets as $title => $rows) {
            $book->createSheet()->setTitle($title)->fromArray($rows, null, 'A1', true);
        }
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'imp');
        (new Xlsx($book))->save($path);

        return $path;
    }

    private function file(string $body): string
    {
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $body);

        return $path;
    }

    private function upload(array $rows, string $kind = 'students', int $org = 4)
    {
        $path = $this->xlsx(['Sheet1' => $rows]);

        return Livewire::test(Screen::class, ['kind' => $kind])
            ->set('orgId', (string) $org)
            ->set('file', UploadedFile::fake()->createWithContent('list.xlsx', file_get_contents($path)))
            ->call('read')
            ->assertHasNoErrors();
    }

    /** Three children as a school might list them: name on top, no first-line headings. */
    private function students(): array
    {
        return [
            ['DOON SCHOOL - STUDENT LIST 2026-27'],
            [],
            ['S.No', 'Name of Student', "Father's Name", 'Class', 'Sec', 'D.O.B.', 'M/F', 'Father Mobile No.', 'Aadhaar No.', 'Adm. No.', 'Category'],
            [1, 'Aarav Sharma', 'Rakesh Sharma', 'VI', 'A', '15/08/2014', 'M', 9876543210, 123412341234, 1245, 'GEN'],
            [2, 'Diya Verma', 'Mohan Verma', '6th', 'B', 41866, 'Girl', '+91 98765-43211', '12341234', 1246, 'OBC'],
            [3, 'Kabir Khan', 'Imran Khan', '7', '', '03-02-13', 'Boy', '98765', '', 1247, 'GEN'],
        ];
    }

    private function row(int $no): DataImportRow
    {
        return DataImportRow::where('row_no', $no)->latest('id')->firstOrFail();
    }

    private function run_(DataImport $import): void
    {
        (new RunDataImport($import->id))->handle();
    }

    // ─── Reading ─────────────────────────────────────────────────────────

    public function test_a_school_s_own_list_is_read_with_its_headings_found_and_matched(): void
    {
        $sheet = SheetReader::read($this->xlsx(['List' => $this->students()]), 'students');

        $this->assertCount(3, $sheet['rows']);
        $this->assertSame(4, $sheet['rows'][0]['row_no'], 'the line’s own number in Excel');
        $this->assertSame('9876543210', $sheet['rows'][0]['cells'][7], 'a mobile in full');
        $this->assertSame('123412341234', $sheet['rows'][0]['cells'][8]);

        $map = ImportFields::guess('students', $sheet['columns']);
        $at  = fn (string $f) => $sheet['columns'][$map[$f]] ?? null;
        $this->assertSame('Name of Student', $at('name'));
        $this->assertSame("Father's Name", $at('father_name'));
        $this->assertSame('Father Mobile No.', $at('mobile'));
        $this->assertSame('D.O.B.', $at('dob'));
        $this->assertSame('M/F', $at('gender'));
        $this->assertSame('Sec', $at('section'));
        $this->assertSame('Adm. No.', $at('registration_number'));
        $this->assertArrayNotHasKey('mother_name', $map);
        $this->assertNotContains(0, $map, 'S.No is nothing of the student’s');
    }

    public function test_hindi_headings_are_matched(): void
    {
        $map = ImportFields::guess('students', ['क्र.सं.', 'छात्र का नाम', 'पिता का नाम', 'माता का नाम', 'कक्षा', 'जन्म तिथि', 'लिंग', 'मोबाइल नंबर', 'आधार संख्या', 'पता']);

        $this->assertSame(['name' => 1, 'father_name' => 2, 'mother_name' => 3, 'class' => 4, 'dob' => 5, 'gender' => 6, 'mobile' => 7, 'aadhar_no' => 8, 'local_address' => 9],
            collect($map)->sort()->all());
    }

    public function test_our_own_sample_file_matches_every_field(): void
    {
        foreach (['students', 'teachers'] as $kind) {
            $fields = ImportFields::for($kind);
            $names  = array_values(array_map(fn ($f) => $f['label'] . ($f['required'] ? ' *' : ''), $fields));
            $this->assertEquals(array_flip(array_keys($fields)), ImportFields::guess($kind, $names), $kind);
        }

        Excel::fake();
        Excel::swap($this->app->make('excel'));
        Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')->call('exportSample')->assertFileDownloaded('superlms-students-sample.xlsx');
    }

    public function test_a_sheet_for_each_class_is_read_whole_and_other_sheets_are_named(): void
    {
        $sheet = SheetReader::read($this->xlsx([
            'Class 6' => [['Name', 'Father Name', 'DOB', 'Gender', 'Mobile'], ['A One', 'F One', '01/01/2014', 'M', '9876543210']],
            'Class 7' => [['Mobile No', 'Student Name', 'Father', 'Gender', 'Date of Birth'], ['9876543211', 'B Two', 'F Two', 'F', '02/02/2013']],
            'Fees'    => [['Month', 'Amount'], ['April', 500]],
        ]), 'students');

        $this->assertSame(['Class 6', 'Class 7'], $sheet['sheets']);
        $this->assertSame(['Fees'], $sheet['left_out']);
        $this->assertCount(5, $sheet['columns'], 'the same five columns, in another order and other words');
        $this->assertSame(['B Two', 'F Two', '02/02/2013', 'F', '9876543211'], $sheet['rows'][1]['cells']);
    }

    public function test_files_that_are_not_a_list_say_why(): void
    {
        foreach ([
            [$this->file('%PDF-1.7 ...'), 'This is a PDF'],
            [$this->file('<html><table><tr><td>Name</td></tr></table></html>'), 'web page saved as Excel'],
            [$this->file("\x89PNG\x00\x01\x02"), 'not an Excel'],
            [$this->file("PK\x03\x04broken"), 'could not be opened'],
            [$this->file(''), 'empty'],
            [$this->file("Month,Amount\nApril,500\n"), 'column headings'],
            [$this->file("Name,Class,Mobile\n"), 'no rows'],
        ] as [$path, $why]) {
            try {
                SheetReader::read($path, 'students');
                $this->fail($why);
            } catch (ImportException $e) {
                $this->assertStringContainsString($why, $e->getMessage());
            }
        }
    }

    public function test_a_formula_is_never_worked_out(): void
    {
        $sheet = SheetReader::read($this->xlsx(['S' => [['Name', 'Class', 'Mobile'], ['=CONCATENATE("A","B")', '=WEBSERVICE("http://example.com/x")', '9876543210']]]), 'students');

        Http::assertNothingSent();
        $this->assertSame('9876543210', $sheet['rows'][0]['cells'][2]);
    }

    // ─── Cleaning ────────────────────────────────────────────────────────

    public function test_dates_mobiles_and_words_as_schools_write_them(): void
    {
        foreach (['15/08/2014' => '2014-08-15', '15-8-14' => '2014-08-15', '15.08.2014' => '2014-08-15', '2014-08-15' => '2014-08-15',
                  '15-Aug-2014' => '2014-08-15', '15 August 2014' => '2014-08-15', '15th Aug 2014' => '2014-08-15', 'Aug 15, 2014' => '2014-08-15',
                  '41866' => '2014-08-15', '2014-08-15 00:00:00' => '2014-08-15', '05/03/88' => '1988-03-05'] as $raw => $date) {
            $this->assertSame([$date, null, null], Clean::date((string) $raw), (string) $raw);
        }
        foreach (['31/02/2014', '15/15/2014', 'abc', '2014', '99999'] as $raw) {
            $this->assertNotNull(Clean::date($raw)[1], $raw);
        }

        // A column that can only be month first is read so; a mixed one is not.
        $this->assertTrue(Clean::monthFirst(['05/03/2014', '08/25/2014']));
        $this->assertFalse(Clean::monthFirst(['25/08/2014', '08/25/2014']));
        $this->assertFalse(Clean::monthFirst(['05/03/2014']));
        $this->assertSame('2014-08-05', Clean::date('08/05/2014', true)[0]);

        foreach (['9876543210', '+91 98765 43210', '09876543210', '919876543210', '98765-43210'] as $raw) {
            $this->assertSame(['9876543210', null, null], Clean::mobile($raw), $raw);
        }
        $this->assertSame('9876543210', Clean::mobile('9876543210 / 9123456780')[0]);
        $this->assertNotNull(Clean::mobile('9876543210 / 9123456780')[2]);
        $this->assertNotNull(Clean::mobile('98765')[1]);
        $this->assertStringContainsString('shortened', Clean::digits('1.23412E+11', 12, 'Aadhaar')[1]);

        $this->assertSame(['male', 'female', 'female', 'other'], array_map(fn ($g) => Clean::gender($g)[0], ['M', 'Girl', 'लड़की', 'Other']));
        $this->assertSame('Mohd Ali', Clean::teacherName('Mohd. Ali')[0]);
        $this->assertNotNull(Clean::teacherName('मीरा')[1]);
        $this->assertSame(['', null, null], Clean::email('N/A'));
    }

    public function test_classes_are_found_by_any_of_their_names_and_never_guessed(): void
    {
        $m = new ClassMatcher(4);

        foreach ([['6', 'A'], ['VI', 'a'], ['6th', 'Sec A'], ['Class-6', '(A)'], ['VI-A', ''], ['6A', ''], ['Std. 6', '6-A'], ['SIXTH', 'Section A']] as [$c, $s]) {
            $this->assertSame(['standard' => 6, 'section' => 61], $m->match($c, $s), "{$c} / {$s}");
        }
        $this->assertSame(['standard' => 6, 'section' => 62], $m->match('6', 'B'));
        $this->assertSame(['standard' => 8, 'section' => 81], $m->match('KG-1', ''), 'the only section of LKG');
        $this->assertSame(['standard' => 11, 'section' => 111], $m->match('XI', 'A'));

        $this->assertSame(['standard' => 6, 'section' => null], $m->match('6', ''), 'two sections: which one is not said');
        $this->assertSame(['standard' => 6, 'section' => null], $m->match('6', 'C'));
        $this->assertSame(['standard' => null, 'section' => null], $m->match('VIII', 'A'), 'not section I of Class 7');
        $this->assertSame(['standard' => null, 'section' => null], $m->match('', 'A'));
    }

    // ─── On screen ───────────────────────────────────────────────────────

    /** Import is the school's own now (Schools → a school → Other → Import): the list has no Import. */
    public function test_the_list_page_has_no_import_of_its_own(): void
    {
        Livewire::test(Student::class)
            ->assertSee('Add New Student')->assertDontSeeHtml('openImport')->assertDontSee('Import Students');
    }

    public function test_every_line_is_checked_and_nobody_is_added_by_reading(): void
    {
        $page = $this->upload($this->students());

        $this->assertSame(0, StudentDetail::count());
        $aarav = $this->row(4);
        $this->assertSame('ready', $aarav->status);
        $this->assertSame([6, 61, '2014-08-15', 'male', '9876543210', '123412341234', '1245'], [
            $aarav->data['standard_id'], $aarav->data['section_id'], $aarav->data['dob'], $aarav->data['gender'],
            $aarav->data['mobile'], $aarav->data['aadhar_no'], $aarav->data['registration_number'],
        ]);

        // Diya's Aadhaar has 8 digits: not needed, so it is left blank and said.
        $diya = $this->row(5);
        $this->assertSame(['ready', '', 62, '2014-08-15'], [$diya->status, $diya->data['aadhar_no'], $diya->data['section_id'], $diya->data['dob']]);
        $this->assertStringContainsString('will be left blank', $diya->notes[0]);

        // Kabir's mobile is needed: he waits. His class has one section.
        $kabir = $this->row(6);
        $this->assertSame('error', $kabir->status);
        $this->assertSame(['mobile'], array_keys($kabir->errors));
        $this->assertSame(71, $kabir->data['section_id']);

        $page->assertSeeText('Import 2 students')->assertSee('Mobile number must be exactly 10 digits.')->assertSee('Not imported: S.No, Category');

        // Corrected on screen.
        $page->call('fix', $kabir->id, 'mobile', '98765 43212')->assertSeeText('Import 3 students');
        $this->assertSame('ready', $this->row(6)->status);
    }

    public function test_what_a_file_holds_is_kept_encrypted(): void
    {
        $this->upload($this->students());
        $line = json_encode(DB::table('data_import_rows')->where('row_no', 4)->first());

        foreach (['Aarav', 'Rakesh', '123412341234', '9876543210'] as $said) {
            $this->assertStringNotContainsString($said, $line);
        }
    }

    public function test_an_unknown_class_is_picked_once_for_all_its_lines(): void
    {
        $page = $this->upload([
            ['Name', 'Father Name', 'Class', 'Section', 'DOB', 'Gender', 'Mobile'],
            ['A One', 'F One', 'Senior', 'A', '01/01/2014', 'M', '9876543210'],
            ['B Two', 'F Two', 'Senior', 'A', '02/01/2014', 'M', '9876543211'],
            ['C Three', 'F Three', 'Senior', 'B', '03/01/2014', 'M', '9876543212'],
        ]);
        $this->assertSame(3, DataImportRow::where('status', 'error')->count());

        $page->call('setClass', 'senior|a', '7');
        $this->assertSame([71, 71], DataImportRow::where('status', 'ready')->get()->map(fn ($r) => $r->data['section_id'])->all());

        // Another school's class is no answer.
        $page->call('setClass', 'senior|b', '50', '501');
        $this->assertSame('error', $this->row(4)->status);

        // One line can go elsewhere than its group.
        $page->call('fixClass', $this->row(2)->id, '6', '62');
        $this->assertSame([6, 62], [$this->row(2)->data['standard_id'], $this->row(2)->data['section_id']]);
        $this->assertSame(7, $this->row(3)->data['standard_id']);
    }

    public function test_a_column_can_be_matched_by_hand(): void
    {
        $page = $this->upload([
            ['Name', 'Head of Family', 'Class', 'Section', 'DOB', 'Gender', 'Mobile'],
            ['A One', 'F One', '6', 'A', '01/01/2014', 'M', '9876543210'],
        ]);
        $this->assertSame("Father's Name is missing.", $this->row(2)->errors['father_name']);
        $page->assertSee("Not found: Father's Name");

        $page->call('setColumn', 'father_name', '1');
        $this->assertSame('ready', $this->row(2)->status);
        $this->assertSame('F One', $this->row(2)->data['father_name']);
    }

    public function test_someone_already_in_the_school_or_twice_in_the_file_is_not_ready(): void
    {
        StudentDetail::create(['organization_id' => 4, 'full_name' => 'AARAV  SHARMA', 'father_name' => 'Mr. Rakesh Sharma', 'dob' => '2014-08-15', 'admission_no' => '26TDS140001']);

        $rows   = $this->students();
        $rows[] = [4, 'Diya verma', 'Mohan Verma', '6', 'A', '15/08/2014', 'F', '9876543299', '', '', ''];
        $page   = $this->upload($rows);

        $this->assertSame('duplicate', $this->row(4)->status);
        $this->assertStringContainsString('26TDS140001', $this->row(4)->notes[0]);
        $this->assertSame('duplicate', $this->row(7)->status);
        $this->assertStringContainsString('row 5', implode(' ', $this->row(7)->notes));

        // The first Diya left out: the second is no longer twice.
        $page->call('toggleSkip', $this->row(5)->id);
        $this->assertSame(['skipped', 'ready'], [$this->row(5)->status, $this->row(7)->status]);
        $page->call('toggleSkip', $this->row(5)->id);
        $this->assertSame(['ready', 'duplicate'], [$this->row(5)->status, $this->row(7)->status]);
    }

    public function test_a_school_account_s_email_is_not_given_to_a_student(): void
    {
        $this->upload([
            ['Name', 'Father Name', 'Class', 'Section', 'DOB', 'Gender', 'Mobile', 'Email'],
            ['A One', 'F One', '6', 'A', '01/01/2014', 'M', '9876543210', 'SUPER@example.com'],
        ]);

        $this->assertSame(['ready', ''], [$this->row(2)->status, $this->row(2)->data['email']]);
        $this->assertStringContainsString('school account', $this->row(2)->notes[0]);
    }

    // ─── Adding ──────────────────────────────────────────────────────────

    public function test_import_asks_first_and_then_adds_as_the_add_form_does(): void
    {
        $page   = $this->upload($this->students());
        $import = DataImport::first();

        $page->call('ask')->assertSee('Add 2 students?')->call('start')->assertHasErrors('active');
        Queue::assertNothingPushed();

        $page->set('active', '1')->call('start')->assertHasNoErrors();
        $page->call('start');   // pressed twice
        Queue::assertPushed(RunDataImport::class, 1);
        $this->assertSame('queued', $import->fresh()->status);

        $this->run_($import);

        $this->assertSame(['done', 2, 2, 'none'], [$import->fresh()->status, $import->fresh()->total, $import->fresh()->done, $import->fresh()->welcome]);
        [$aarav, $diya] = StudentDetail::orderBy('id')->get()->all();
        $this->assertSame(['Aarav Sharma', 6, 61, '26TDS140001', '06001', 'CBSE', '1245', '123412341234'],
            [$aarav->full_name, $aarav->standard_id, $aarav->section_id, $aarav->admission_no, $aarav->roll_no, $aarav->board, $aarav->registration_number, $aarav->aadhar_no]);
        $this->assertSame(['26TDS140002', '06002'], [$diya->admission_no, $diya->roll_no]);

        $user = $aarav->user;
        $this->assertSame(['user', 4, '', 1], [$user->role, $user->organization_id, $user->email, (int) $user->is_active]);
        $this->assertTrue(password_verify($user->plainPassword(), $user->password), 'a password they can be told');

        // Their details are in their own record now, not here; Kabir's line waits.
        $this->assertNull(DB::table('data_import_rows')->where('row_no', 4)->value('raw'));
        $this->assertSame('error', $this->row(6)->status);
        Queue::assertNotPushed(SendImportWelcomes::class);
        Http::assertNothingSent();
    }

    public function test_started_again_after_a_cut_nobody_is_added_twice(): void
    {
        $page   = $this->upload($this->students());
        $import = DataImport::first();
        $page->set('active', '0')->call('start');

        $this->run_($import);
        $import->update(['status' => 'running']);
        $this->run_($import);

        $this->assertSame(2, StudentDetail::count());
        $this->assertSame(0, (int) User::where('role', 'user')->max('is_active'));
    }

    public function test_one_added_by_hand_meanwhile_is_not_added_again(): void
    {
        $page   = $this->upload($this->students());
        $import = DataImport::first();
        $page->set('active', '1')->call('start');
        StudentDetail::create(['organization_id' => 4, 'full_name' => 'Aarav Sharma', 'father_name' => 'Rakesh Sharma', 'dob' => '2014-08-15']);

        $this->run_($import);

        $this->assertSame(1, StudentDetail::where('full_name', 'Aarav Sharma')->count());
        $this->assertSame('duplicate', $this->row(4)->status);
        $this->assertSame(2, StudentDetail::count());
    }

    public function test_the_rest_can_be_corrected_and_added_after(): void
    {
        $page   = $this->upload($this->students());
        $import = DataImport::first();
        $page->set('active', '1')->call('start');
        $this->run_($import);

        $page->call('$refresh')->assertSee('2 students added')->assertSee('1 row was not added');
        $page->call('exportLeftOut')->assertFileDownloaded('not-added-doon-school.xlsx');

        $page->call('fixRest')->call('fix', $this->row(6)->id, 'mobile', '9876543212')->assertSeeText('Import 1 student')
            ->set('active', '1')->call('start');
        $this->run_($import);

        $this->assertSame(3, StudentDetail::count());
        $this->assertSame('07001', StudentDetail::where('full_name', 'Kabir Khan')->value('roll_no'));
        $page->call('$refresh')->assertSee('3 students added');
    }

    public function test_teachers_are_added_with_a_username_and_their_own_employee_id(): void
    {
        $old = User::forceCreate(['name' => 'Ravi Kumar', 'email' => 'r@example.com', 'role' => 'teacher', 'organization_id' => 4, 'mobile_number' => '9000000001', 'username' => 'ravi@tds']);
        TeacherDetail::create(['user_id' => $old->id, 'organization_id' => 4, 'employee_id' => 'E1']);

        $page = $this->upload([
            ['Teacher Name', 'Emp ID', 'Email', 'Mobile', 'DOB', 'Gender', 'Qualification', 'Address', 'Pin Code', 'DOJ'],
            ['Meera Sharma', 'E2', 'meera@example.com', '9000000002', '05/03/1988', 'F', 'M.Sc.', 'Jaipur', 302001, ''],
            ['Mohd. Ali', 'e1', 'ali@example.com', '9000000003', '05/03/1985', 'M', 'B.Ed.', 'Jaipur', 302001, '01/07/2020'],
            ['Ravi Kumar', 'E9', 'r@example.com', '9000000001', '05/03/1985', 'M', 'B.Ed.', 'Jaipur', 302001, ''],
            ['Meera Gupta', 'E2', 'g@example.com', '9000000004', '05/03/1985', 'F', 'B.Ed.', 'Jaipur', 302001, ''],
        ], 'teachers');

        $this->assertSame(['ready', 'error', 'duplicate', 'error'], DataImportRow::orderBy('id')->pluck('status')->all());
        $this->assertStringContainsString('already given to Ravi Kumar', $this->row(3)->errors['employee_id']);
        $this->assertStringContainsString('row 2', $this->row(5)->errors['employee_id']);

        $page->call('fix', $this->row(3)->id, 'employee_id', 'E3')->call('fix', $this->row(5)->id, 'employee_id', 'E4')
            ->set('active', '1')->call('start');
        $this->run_(DataImport::first());

        $this->assertSame(['ravi@tds', 'meera@tds', 'mohd@tds', 'meera2@tds'], User::where('role', 'teacher')->orderBy('id')->pluck('username')->all());
        $meera = User::where('username', 'meera@tds')->first();
        $this->assertSame(['1988-03-05', 'female'], [substr((string) $meera->getRawOriginal('dob'), 0, 10), $meera->gender]);
        $this->assertSame(['E2', null], TeacherDetail::where('user_id', $meera->id)->get(['employee_id', 'date_of_joining'])->map(fn ($t) => [$t->employee_id, $t->date_of_joining])->first());
        $this->assertSame('Mohd Ali', User::where('username', 'mohd@tds')->value('name'));
    }

    // ─── Welcome messages ────────────────────────────────────────────────

    public function test_welcomes_go_only_when_asked_for_and_once(): void
    {
        $this->whatsApp();
        $page   = $this->upload($this->students());
        $import = DataImport::first();
        $page->set('active', '1')->call('start');
        $this->run_($import);
        Http::assertNothingSent();

        $page->call('$refresh')->assertSee('2 students have not been sent their login yet.')->call('sendWelcomes');
        Queue::assertPushed(SendImportWelcomes::class, 1);

        (new SendImportWelcomes($import->id))->handle();
        $this->assertSame('sent', $import->fresh()->welcome);
        Http::assertSentCount(2);

        $import->update(['welcome' => 'queued']);
        (new SendImportWelcomes($import->id))->handle();
        Http::assertSentCount(2);
    }

    public function test_send_now_follows_the_import(): void
    {
        $page   = $this->upload($this->students());
        $import = DataImport::first();
        $page->set('active', '1')->set('welcome', 'now')->call('start');
        Queue::assertNotPushed(SendImportWelcomes::class);

        $this->run_($import);
        Queue::assertPushed(SendImportWelcomes::class, 1);
    }

    public function test_a_teacher_s_welcome_email_is_the_add_form_s(): void
    {
        $this->whatsApp();
        config(['services.zeptomail.api_token' => 'z', 'services.zeptomail.api_url' => 'https://mail.example.test', 'services.zeptomail.teacher_password_template_key' => 'teacher-tpl']);
        $page = $this->upload([
            ['Teacher Name', 'Emp ID', 'Email', 'Mobile', 'DOB', 'Gender', 'Qualification', 'Address', 'Pin Code'],
            ['Meera Sharma', 'E2', 'meera@example.com', '9000000002', '05/03/1988', 'F', 'M.Sc.', 'Jaipur', 302001],
        ], 'teachers');
        $page->set('active', '1')->call('start');
        $import = DataImport::first();
        $this->run_($import);
        $page->call('sendWelcomes');
        (new SendImportWelcomes($import->id))->handle();

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/email/template') && $r['template_key'] === 'teacher-tpl'
            && $r['merge_info']['username'] === 'meera@tds' && $r['to'][0]['email_address']['address'] === 'meera@example.com');
        Http::assertSentCount(2);   // the email and the WhatsApp
    }

    private function whatsApp(): void
    {
        config(['services.whatsapp.enabled' => true, 'services.whatsapp.token' => 't', 'services.whatsapp.phone_number_id' => 'p']);
        Schema::create('account_setup_links', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('token_hash'); $t->string('password_hash')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps();
        });
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    }

    // ─── Whose it is ─────────────────────────────────────────────────────

    public function test_a_file_is_its_uploader_s_and_a_sub_super_admin_keeps_to_their_school(): void
    {
        $this->upload($this->students());
        $import = DataImport::first();
        $row    = $this->row(6);

        $sub = User::forceCreate(['name' => 'Sub', 'email' => 'sub@example.com', 'role' => 'sub-super-admin', 'allowed_organization_id' => 5, 'permissions' => json_encode(['super-admin.students'])]);
        $this->actingAs($sub);

        Livewire::test(Screen::class, ['kind' => 'students'])
            ->assertSet('orgId', '5')->assertDontSee('Doon School')
            ->set('importId', $import->id)->assertSet('importId', $import->id)->assertDontSee('Aarav')
            ->call('fix', $row->id, 'mobile', '9876543212')->call('start')->call('discard', $import->id)
            ->set('orgId', '4')->set('file', UploadedFile::fake()->createWithContent('l.csv', "Name,Class,Mobile\nA,6,9876543210\n"))
            ->call('read')->assertHasErrors('orgId');

        $this->assertSame('error', $row->fresh()->status);
        $this->assertSame(1, DataImport::count());
        Queue::assertNothingPushed();
    }

    public function test_no_line_can_be_read_from_the_browser_by_its_id(): void
    {
        $this->upload($this->students());

        $this->expectException(\Livewire\Exceptions\MethodNotFoundException::class);
        Livewire::test(Screen::class, ['kind' => 'students'])->call('shown', $this->row(4)->id, 'aadhar_no');
    }

    public function test_old_files_go_and_the_people_stay(): void
    {
        $page = $this->upload($this->students());
        $page->set('active', '1')->call('start');
        $this->run_(DataImport::first());

        $this->artisan('imports:purge-old')->assertSuccessful();
        $this->assertSame(1, DataImport::count());

        $this->travel(8)->days();
        $this->artisan('imports:purge-old')->assertSuccessful();
        $this->assertSame([0, 0, 2], [DataImport::count(), DataImportRow::count(), StudentDetail::count()]);
    }

    public function test_nothing_in_a_file_turns_into_a_formula_in_ours(): void
    {
        $raw  = Excel::raw(new ImportSheetExport([['title' => 'S', 'headings' => ['Name', 'Mobile'], 'rows' => [['=1+1', '09876543210']], 'fill' => false]]), \Maatwebsite\Excel\Excel::XLSX);
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($this->file($raw));

        $this->assertSame(['s', '=1+1'], [$book->getActiveSheet()->getCell('A2')->getDataType(), $book->getActiveSheet()->getCell('A2')->getValue()]);
        $this->assertSame('09876543210', $book->getActiveSheet()->getCell('B2')->getValue());
    }

    // ─── A PDF or photos, read by the AI ─────────────────────────────────

    /** Gemini answering each request in turn with these pages (or HTTP statuses). */
    private function gemini(array ...$pages): void
    {
        config(['gemini.api_key' => 'test-key', 'gemini.base_url' => 'https://gemini.test/v1beta', 'gemini.enabled' => true,
                'gemini.model' => 'lite', 'gemini.fallback_models' => '', 'gemini.import_models' => 'flash']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        $answers = Http::sequence();
        foreach ($pages as $page) {
            isset($page['status'])
                ? $answers->push(['error' => ['message' => 'busy']], $page['status'])
                : $answers->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($page)]]]]]]);
        }
        Http::fake(['gemini.test/*' => $answers]);
    }

    private function readAll(): DataImport
    {
        $import = DataImport::latest('id')->first();
        for ($i = 0; $i < 10 && $import->fresh()->reading() && !$import->fresh()->option('read_error'); $i++) {
            (new ReadImportDocument($import->id))->handle();
        }

        return $import->fresh();
    }

    private function pdf(int $pages = 2): string
    {
        return "%PDF-1.4\n" . implode("\n", array_map(fn ($n) => "{$n} 0 obj << /Type /Page /Parent 9 0 R >> endobj", range(1, $pages))) . "\n9 0 obj << /Type /Pages >> endobj\n%%EOF";
    }

    private const HEADINGS = ['S.No', 'Name of Student', "Father's Name", 'Class', 'Sec', 'DOB', 'Gender', 'Mobile'];

    public function test_a_pdf_is_read_page_by_page_into_the_same_check(): void
    {
        $this->gemini(
            ['is_list' => true, 'pages' => 2, 'headings' => self::HEADINGS, 'rows' => [
                ['1', 'Aarav Sharma', 'Rakesh Sharma', 'VI', 'A', '15/08/2014', 'M', '9876543210'],
                ['2', 'Diya Verma', 'Mohan Verma', '6', 'B', '20/08/2014', 'F', '98765[?]3211'],
            ]],
            ['is_list' => true, 'headings' => self::HEADINGS, 'rows' => [
                self::HEADINGS,
                ['3', 'Kabir Khan', 'Imran Khan', '7', 'A', '03/02/2013', 'M', '9876543212'],
            ]],
        );

        $page = Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('file', UploadedFile::fake()->createWithContent('list.pdf', $this->pdf()))
            ->call('read')->assertHasNoErrors()->assertSee('Reading the PDF…')->assertSee('Page 1 of 2');

        $import = DataImport::first();
        $this->assertSame('reading', $import->status);
        Queue::assertPushed(ReadImportDocument::class, 1);
        $kept = $import->option('files')[0];
        $this->assertSame(['application/pdf', 2], [$kept['type'], $kept['pages']]);
        $this->assertStringNotContainsString('/Type /Page', Storage::disk('s3')->get($kept['key']), 'kept encrypted');

        $import = $this->readAll();

        $this->assertSame('draft', $import->status);
        $this->assertFalse(Storage::disk('s3')->exists($kept['key']), 'the file goes once read');
        $this->assertSame(3, DataImportRow::count(), 'the repeated headings are not a row');
        $this->assertSame(['ready', 'error', 'ready'], DataImportRow::orderBy('id')->pluck('status')->all());
        $this->assertStringContainsString('could not be read clearly', DataImportRow::orderBy('id')->get()[1]->errors['mobile']);
        $this->assertSame(['Page 1', 'Page 1', 'Page 2'], DataImportRow::orderBy('id')->pluck('sheet')->all());

        Http::assertSent(fn ($r) => str_contains($r->url(), 'models/flash:generateContent')
            && $r['contents'][0]['parts'][0]['inline_data']['mime_type'] === 'application/pdf'
            && str_contains($r['contents'][0]['parts'][1]['text'], 'Read only page 2')
            && str_contains($r['contents'][0]['parts'][1]['text'], 'Name of Student'));
        Http::assertSentCount(2);

        $page->call('$refresh')->assertSeeText('Import 2 students')->assertSee('Page 1: 2 rows, Page 2: 1 row')
            ->call('fix', DataImportRow::orderBy('id')->get()[1]->id, 'mobile', '9876543211')->assertSeeText('Import 3 students');
    }

    public function test_photos_are_read_in_turn_and_their_columns_put_together(): void
    {
        $this->gemini(
            ['is_list' => true, 'headings' => ['Name', 'Father Name', 'Class', 'DOB', 'Gender', 'Mobile'], 'rows' => [
                ['Aarav Sharma', 'Rakesh Sharma', '7', '15/08/2014', 'M', '9876543210'],
            ]],
            ['is_list' => true, 'headings' => ['Mobile', 'Name', 'Father Name', 'Class', 'DOB', 'Gender', 'Aadhaar'], 'rows' => [
                ['9876543211', 'Diya Verma', 'Mohan Verma', '7', '20/08/2014', 'F', '123412341234'],
            ]],
        );

        $page = Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('photo', UploadedFile::fake()->image('page1.jpg', 40, 40))
            ->set('photo', UploadedFile::fake()->image('page2.png', 40, 40))
            ->assertSee('2 photos')->assertSee('page2.png')
            ->call('read')->assertHasNoErrors()->assertSee('Reading the photos…');

        $import = $this->readAll();

        $this->assertSame(['Name', 'Father Name', 'Class', 'DOB', 'Gender', 'Mobile', 'Aadhaar'], $import->columns);
        $rows = DataImportRow::orderBy('id')->get();
        $this->assertSame(['Diya Verma', '9876543211', '123412341234'], [$rows[1]->data['name'], $rows[1]->data['mobile'], $rows[1]->data['aadhar_no']]);
        $this->assertSame(['ready', 'ready'], $rows->pluck('status')->all());
        Http::assertSent(fn ($r) => $r['contents'][0]['parts'][0]['inline_data']['mime_type'] === 'image/png' && $r['contents'][0]['parts'][1]['text'] !== '');
        $page->call('$refresh')->assertSeeText('Import 2 students');
    }

    public function test_only_photos_go_together_and_nothing_else_is_read_by_the_ai(): void
    {
        $this->gemini();
        Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('photo', UploadedFile::fake()->image('page1.jpg', 40, 40))
            ->set('photo', UploadedFile::fake()->createWithContent('list.pdf', $this->pdf()))
            ->call('read')->assertHasErrors(['file' => 'Choose photos only, or one PDF.']);

        Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('photo', UploadedFile::fake()->image('page1.jpg', 40, 40))
            ->set('photo', UploadedFile::fake()->createWithContent('notes.txt', 'hello'))
            ->call('read')->assertHasErrors('file');

        $this->assertSame([0, 0], [DataImport::count(), count(Storage::disk('s3')->allFiles('imports'))]);
        Http::assertNothingSent();
    }

    public function test_without_the_ai_a_pdf_is_turned_away_and_excel_still_works(): void
    {
        config(['gemini.api_key' => null]);
        Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('file', UploadedFile::fake()->createWithContent('list.pdf', $this->pdf()))
            ->call('read')->assertHasErrors('file')->assertSee('not set up');

        $this->upload($this->students());
        $this->assertSame(3, DataImportRow::count());
    }

    public function test_a_busy_ai_is_waited_for_and_then_left_to_try_again(): void
    {
        // Two models asked each time, both busy: six times over.
        $this->gemini(...array_fill(0, 12, ['status' => 429]), ...[['is_list' => true, 'pages' => 1, 'headings' => self::HEADINGS, 'rows' => [
            ['1', 'Aarav Sharma', 'Rakesh Sharma', 'VI', 'A', '15/08/2014', 'M', '9876543210'],
        ]]]);
        $page = Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('file', UploadedFile::fake()->createWithContent('list.pdf', $this->pdf(1)))->call('read');
        $import = DataImport::first();

        (new ReadImportDocument($import->id))->handle();
        Queue::assertPushed(ReadImportDocument::class, fn ($job) => $job->delay !== null);
        $this->assertNull($import->fresh()->option('read_error'));

        $import = $this->readAll();
        $this->assertStringContainsString('very busy', $import->option('read_error'));
        $page->call('$refresh')->assertSee('Reading stopped')->assertSee('Try again');

        $page->call('readAgain');
        $this->assertNull($import->fresh()->option('read_error'));
        $this->assertSame('draft', $this->readAll()->status);
        $this->assertSame(1, DataImportRow::count());
    }

    public function test_a_photo_with_no_list_says_so_and_can_be_removed(): void
    {
        $this->gemini(['is_list' => false, 'headings' => [], 'rows' => []]);
        $page = Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('file', UploadedFile::fake()->image('selfie.jpg', 40, 40))->call('read');

        $import = $this->readAll();
        $this->assertSame('No list of students was found in this file.', $import->option('read_error'));
        $key = $import->option('files')[0]['key'];

        $page->call('$refresh')->assertSee('No list of students was found')->call('discard', $import->id);
        $this->assertSame([0, false], [DataImport::count(), Storage::disk('s3')->exists($key)]);
    }

    public function test_what_the_ai_answers_is_taken_carefully(): void
    {
        $answer = fn (string $text, string $finish = 'STOP') => ['candidates' => [['finishReason' => $finish, 'content' => ['parts' => [['text' => $text]]]]]];

        $read = DocumentReader::answer($answer("```json\n" . json_encode(['is_list' => true, 'headings' => ['Name', ' Mobile '], 'rows' => [['  A  One ', '9876543210', 'extra'], ['', ''], ['NAME', 'mobile']]]) . "\n```"), 1);
        $this->assertSame([['A One', '9876543210', 'extra']], $read['rows']);
        $this->assertSame([['A', '1']], DocumentReader::answer($answer(json_encode(['is_list' => true, 'headings' => [], 'rows' => [['A', '1']]])))['rows'], 'no headings: rows kept');
        $this->assertSame(['Name', 'Mobile'], $read['headings']);

        foreach ([$answer('{"rows": [', 'MAX_TOKENS'), $answer('not json'), ['promptFeedback' => ['blockReason' => 'SAFETY']]] as $bad) {
            try {
                DocumentReader::answer($bad, 2);
                $this->fail('read');
            } catch (\App\Support\Import\ImportException $e) {
                $this->assertStringStartsWith('Page 2', $e->getMessage());
            }
        }

        // A later page's columns in another order, one new, one row longer than its headings.
        $this->assertSame([['Name', 'Mobile', 'Aadhaar', 'Column 4'], [['A', '98', '12', 'x']]],
            ReadImportDocument::align(['Name', 'Mobile'], ['Mobile', 'Name', 'Aadhaar'], [['98', 'A', '12', 'x']]));

        $this->assertSame(['application/pdf', 'image/jpeg', 'image/png', null], [
            DocumentReader::typeOf($this->pdf()), DocumentReader::typeOf("\xFF\xD8\xFF\xE0rest"), DocumentReader::typeOf("\x89PNG\r\n\x1a\nrest"), DocumentReader::typeOf('Name,Class'),
        ]);
        $this->assertSame([3, null], [DocumentReader::pdfPages($this->pdf(3)), DocumentReader::pdfPages('%PDF-1.7 /ObjStm packed')]);
    }

    public function test_an_unread_file_s_copy_goes_with_the_old_files(): void
    {
        $this->gemini(['status' => 400]);
        Livewire::test(Screen::class, ['kind' => 'students'])->set('orgId', '4')
            ->set('file', UploadedFile::fake()->createWithContent('list.pdf', $this->pdf(1)))->call('read');
        $import = $this->readAll();
        $this->assertStringContainsString('could not be read by Super LMS AI', $import->option('read_error'));

        $this->travel(8)->days();
        $this->artisan('imports:purge-old')->assertSuccessful();
        $this->assertSame([0, []], [DataImport::count(), Storage::disk('s3')->allFiles('imports')]);
    }
}
