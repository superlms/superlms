<?php

namespace Tests\Feature;

use App\Livewire\Admin\IdCard;
use App\Models\User;
use App\Support\IdCardExport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

/**
 * ID Card → Export: the school picks the columns and their order (kept for
 * the next export), and the sheet has them in that order — first column,
 * second… — each photo in its cell, numbers kept as text; the zip carries the
 * sheet and a photos/ folder named as the Photo File Name column says.
 * Students class by class; teachers; and management & staff without teachers.
 */
class IdCardExportTest extends TestCase
{
    private int $org = 7;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('role')->nullable();
            $t->string('image')->nullable(); $t->string('mobile_number')->nullable();
            $t->tinyInteger('is_active')->default(1);
            $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
        });
        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name');
            $t->integer('order')->default(0); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('standard_id'); $t->string('name'); $t->timestamps();
        });
        Schema::create('student_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id')->nullable();
            $t->string('full_name')->nullable(); $t->string('admission_no')->nullable(); $t->string('father_name')->nullable();
            $t->string('aadhar_no')->nullable(); $t->text('image')->nullable();
            $t->unsignedBigInteger('standard_id')->nullable(); $t->unsignedBigInteger('section_id')->nullable();
            $t->timestamps();
        });
        Schema::create('transportations', function (Blueprint $t) {
            $t->id(); $t->string('route_name')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('transportation_students', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('student_detail_id'); $t->unsignedBigInteger('transportation_id'); $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id')->nullable();
            $t->string('employee_id')->nullable(); $t->string('phone')->nullable(); $t->timestamps();
        });
        Schema::create('admin_employees', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->string('type');
            $t->unsignedBigInteger('teacher_detail_id')->nullable(); $t->unsignedBigInteger('driver_detail_id')->nullable();
            $t->string('mobile')->nullable(); $t->string('designation')->nullable(); $t->string('photo')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        foreach (['student_id_cards' => 'student_detail_id', 'teacher_id_cards' => 'teacher_detail_id', 'employee_id_cards' => 'admin_employee_id'] as $table => $holder) {
            Schema::create($table, function (Blueprint $t) use ($holder) {
                $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger($holder);
                $t->string('card_number'); $t->date('issue_date')->nullable(); $t->date('expiry_date')->nullable();
                $t->string('status')->default('active'); $t->timestamps();
            });
        }

        DB::table('organizations')->insert(['id' => $this->org, 'name' => 'Delhi Public School']);
        $this->actingAs(User::forceCreate(['name' => 'Head', 'role' => 'admin', 'organization_id' => $this->org]));

        $six  = DB::table('standards')->insertGetId(['organization_id' => $this->org, 'name' => 'VI', 'order' => 6]);
        $five = DB::table('standards')->insertGetId(['organization_id' => $this->org, 'name' => 'V', 'order' => 5]);
        $a    = DB::table('sections')->insertGetId(['standard_id' => $five, 'name' => 'A']);
        // Each student signs in with a login of their own, active as new students start.
        DB::table('student_details')->insert([
            ['organization_id' => $this->org, 'user_id' => $this->login('Zoya Khan'), 'full_name' => 'Zoya Khan', 'admission_no' => 'ADM-2', 'aadhar_no' => '012345678901',
                'father_name' => 'Imran Khan', 'image' => $this->photo(), 'standard_id' => $five, 'section_id' => $a],
            ['organization_id' => $this->org, 'user_id' => $this->login('Aarav Jain'), 'full_name' => 'Aarav Jain', 'admission_no' => 'ADM-1', 'aadhar_no' => null,
                'father_name' => 'Rohit Jain', 'image' => null, 'standard_id' => $six, 'section_id' => null],
            ['organization_id' => $this->org, 'user_id' => $this->login('Another School'), 'full_name' => 'Another School', 'admission_no' => 'X-1', 'aadhar_no' => null,
                'father_name' => null, 'image' => null, 'standard_id' => $five, 'section_id' => $a],
        ]);
        DB::table('student_details')->where('full_name', 'Another School')->update(['organization_id' => 99]);
    }

    /** A student's login; active unless said otherwise. */
    private function login(string $name, bool $active = true): int
    {
        return DB::table('users')->insertGetId(['name' => $name, 'role' => 'user', 'organization_id' => $this->org, 'is_active' => $active ? 1 : 0]);
    }

    /** A small red photo, as a data: link (resolvePhoto passes those through). */
    private function photo(): string
    {
        $im = imagecreatetruecolor(30, 40);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 40, 40));
        ob_start();
        imagepng($im);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    public function test_whose_data_comes_first_then_its_filters_and_the_cards_columns(): void
    {
        // Nothing picked yet: no filters, no columns, no download.
        $page = Livewire::test(IdCard::class)->call('openExport');
        $this->assertSame('', $page->get('exportType'));
        $this->assertSame([], $page->get('exportColumns'));
        $html = $page->html();
        $this->assertStringContainsString('1 · Whose data', $html);
        $this->assertStringNotContainsString('wire:model.live="exportStandards"', $html);
        $this->assertStringNotContainsString('id-card/export', $html);

        // Students: Active or Inactive comes next, then with or without photos —
        // the filters and Download only after both.
        $page->set('exportType', 'student');
        $this->assertSame('', $page->get('exportStatus'));
        $this->assertSame('', $page->get('exportPhotos'));
        $html = $page->html();
        $this->assertStringContainsString('2 · Active or Inactive', $html);
        $this->assertStringNotContainsString('3 · Photo', $html);
        $this->assertStringNotContainsString('wire:model.live="exportStandards"', $html);
        $this->assertStringNotContainsString('id-card/export', $html);
        $page->set('exportStatus', 'active');
        $html = $page->html();
        $this->assertStringContainsString('3 · Photo', $html);
        $this->assertStringNotContainsString('wire:model.live="exportStandards"', $html);
        $this->assertStringNotContainsString('id-card/export', $html);

        // Then the class and section filters, and the card's own columns —
        // the admission number, and the photo's number beside the photo.
        $page->set('exportPhotos', 'with');
        $this->assertSame(['sr_no', 'name', 'admission_no', 'class', 'father_name', 'mother_name', 'dob', 'address', 'phone', 'photo', 'photo_no'],
            $page->get('exportColumns'));
        $html = $page->html();
        $this->assertStringContainsString('wire:model.live="exportStandards"', $html);
        $this->assertStringContainsString('status=active', $html);
        $this->assertStringContainsString('photos=with', $html);
        $this->assertStringNotContainsString('Add a column', $html);
        $this->assertStringNotContainsString('Preview', $html);
        $this->assertStringNotContainsString('Zoya Khan', $html);
        // With Photo: only Zoya has one.
        $this->assertMatchesRegularExpression('#<strong[^>]*>1</strong> student\b#', $html);

        // Teachers have no class filter.
        $page->set('exportType', 'teacher');
        $this->assertStringNotContainsString('wire:model.live="exportStandards"', $page->html());
        $this->assertSame(IdCardExport::defaults('teacher'), $page->get('exportColumns'));
    }

    public function test_the_panel_keeps_the_order_the_school_puts_the_columns_in(): void
    {
        $page = Livewire::test(IdCard::class)->call('openExport')->set('exportType', 'student');

        $page->call('removeExportColumn', 'sr_no')
            ->call('dropExportColumn', 'dob', 0)        // dragged to the front
            ->call('moveExportColumn', 'class', -1);    // one place earlier

        $cols = $page->get('exportColumns');
        $this->assertSame(['dob', 'name', 'class', 'admission_no'], array_slice($cols, 0, 4));
        $this->assertNotContains('sr_no', $cols);
        // Kept for the next export; Reset brings the card's columns back.
        $this->assertSame($cols, IdCardExport::savedColumns($this->org, 'student'));
        $page->call('resetExportColumns');
        $this->assertSame(IdCardExport::defaults('student'), $page->get('exportColumns'));
    }

    public function test_a_phone_photo_turned_on_its_side_comes_out_upright(): void
    {
        // A 40 × 30 picture whose EXIF says "turn 90° clockwise" (6): seen 30 × 40.
        $im = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($im);
        $jpeg = ob_get_clean();
        $tiff = 'MM' . pack('n', 42) . pack('N', 8) . pack('n', 1)
            . pack('n', 0x0112) . pack('n', 3) . pack('N', 1) . pack('n', 6) . pack('n', 0) . pack('N', 0);
        $app1 = "\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0" . $tiff;
        $rotated = substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);

        $this->assertSame(6, \App\Support\PhotoOrientation::of($rotated));
        $this->assertSame(1, \App\Support\PhotoOrientation::of($jpeg));

        $up = \App\Support\PhotoOrientation::upright(imagecreatefromstring($rotated), 6);
        $this->assertSame([30, 40], [imagesx($up), imagesy($up)]);
    }

    public function test_the_sheet_has_the_columns_in_order_with_each_photo_in_its_cell(): void
    {
        [$path, $name, , $work] = IdCardExport::build($this->org, 'Delhi Public School', 'student',
            ['aadhar_no', 'name', 'photo', 'class', 'father_name'], null, null, 'all', 'xlsx');

        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame(['Aadhaar No', 'Name', 'Photo', 'Class', "Father's Name"],
            [$sheet->getCell('A1')->getValue(), $sheet->getCell('B1')->getValue(), $sheet->getCell('C1')->getValue(),
                $sheet->getCell('D1')->getValue(), $sheet->getCell('E1')->getValue()]);
        // Class order, the Aadhaar number as text with its leading zero.
        $this->assertSame('012345678901', $sheet->getCell('A2')->getValue());
        $this->assertSame('Zoya Khan', $sheet->getCell('B2')->getValue());
        $this->assertSame('Aarav Jain', $sheet->getCell('B3')->getValue());
        // The class carries its section's last letter; no section, the bare class.
        $this->assertSame('V (A)', $sheet->getCell('D2')->getValue());
        $this->assertSame('VI', $sheet->getCell('D3')->getValue());
        $this->assertSame(3, $sheet->getHighestRow());
        // One photo (Aarav has none), over the Photo cell of Zoya's row.
        $drawings = $sheet->getDrawingCollection();
        $this->assertCount(1, $drawings);
        $this->assertSame('C2', $drawings[0]->getCoordinates());
        $this->assertSame('delhi-public-school_students_all_' . now()->format('Y-m-d') . '.xlsx', $name);

        IdCardExport::cleanup($work);
        $this->assertDirectoryDoesNotExist($work);
    }

    public function test_the_class_carries_the_last_letter_of_its_section(): void
    {
        $this->assertSame('V (A)', IdCardExport::classWithSection('V', 'A'));
        $this->assertSame('Class 10 (B)', IdCardExport::classWithSection('Class 10', 'Section B'));
        $this->assertSame('IX (C)', IdCardExport::classWithSection('IX', 'sec-c.'));
        $this->assertSame('VI', IdCardExport::classWithSection('VI', ''));
    }

    public function test_the_zip_has_the_sheet_and_the_photos_named_as_the_sheet_says(): void
    {
        [$path, $name, $mime, $work] = IdCardExport::build($this->org, 'Delhi Public School', 'student',
            ['name', 'photo_file'], null, null, 'all', 'zip');

        $this->assertSame('application/zip', $mime);
        $zip = new ZipArchive();
        $zip->open($path);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[] = $zip->getNameIndex($i);
        }
        $sheet = $zip->getFromName(str_replace('.zip', '.xlsx', $name));
        $zip->close();

        $this->assertContains('photos/ADM-2.jpg', $files);
        $this->assertCount(2, $files);
        $this->assertNotFalse($sheet);

        IdCardExport::cleanup($work);
    }

    public function test_staff_leaves_teachers_out_and_a_class_narrows_the_students(): void
    {
        DB::table('admin_employees')->insert([
            ['organization_id' => $this->org, 'name' => 'Mohan Lal', 'type' => 'management', 'designation' => 'Principal'],
            ['organization_id' => $this->org, 'name' => 'Anita Verma', 'type' => 'teacher', 'designation' => null],
        ]);

        $staff = IdCardExport::people($this->org, 'employee');
        $this->assertSame(['Mohan Lal'], $staff->pluck('name')->all());
        $this->assertSame([['name' => 'Mohan Lal', 'designation' => 'Principal']],
            IdCardExport::rows($this->org, 'employee', $staff, ['name', 'designation']));

        $five = DB::table('standards')->where('name', 'V')->value('id');
        $this->assertSame(['Zoya Khan'], IdCardExport::people($this->org, 'student', $five)->pluck('full_name')->all());

        // Issued / not issued: by an active card.
        $zoya = DB::table('student_details')->where('full_name', 'Zoya Khan')->value('id');
        DB::table('student_id_cards')->insert(['organization_id' => $this->org, 'student_detail_id' => $zoya, 'card_number' => 'ID-1', 'status' => 'active']);
        $this->assertSame(['Zoya Khan'], IdCardExport::people($this->org, 'student', null, null, 'issued')->pluck('full_name')->all());
        $this->assertSame(1, IdCardExport::count($this->org, 'student', null, null, 'not_issued'));
    }

    public function test_several_classes_can_be_picked_together(): void
    {
        $five  = DB::table('standards')->where('name', 'V')->value('id');
        $six   = DB::table('standards')->where('name', 'VI')->value('id');
        $seven = DB::table('standards')->insertGetId(['organization_id' => $this->org, 'name' => 'VII', 'order' => 7]);
        DB::table('student_details')->insert(['organization_id' => $this->org, 'user_id' => $this->login('Kabir Rao'), 'full_name' => 'Kabir Rao', 'standard_id' => $seven]);

        // V and VI, not VII — in class order; "5,6" means the same as [5, 6].
        $this->assertSame(['Zoya Khan', 'Aarav Jain'],
            IdCardExport::people($this->org, 'student', [$six, $five])->pluck('full_name')->all());
        $this->assertSame(2, IdCardExport::count($this->org, 'student', "{$five},{$six}"));
        // A section narrows only one class: with two classes it is let go.
        $a = DB::table('sections')->where('name', 'A')->value('id');
        $this->assertSame(2, IdCardExport::count($this->org, 'student', [$five, $six], $a));
        $this->assertSame(1, IdCardExport::count($this->org, 'student', [$five], $a));

        // The panel: tick two classes; the count follows and the section waits for one class.
        // (Every student with a photo, so With Photo has them all.)
        DB::table('users')->where('role', 'user')->update(['image' => 'https://cdn.test/p.jpg']);
        $page = Livewire::test(IdCard::class)->call('openExport')->set('exportType', 'student')
            ->set('exportStatus', 'active')->set('exportPhotos', 'with')
            ->set('exportStandards', [(string) $five, (string) $six]);
        $html = $page->html();
        $this->assertMatchesRegularExpression('#<strong[^>]*>2</strong> students#', $html);
        $this->assertStringContainsString('V, VI', $html);
        $this->assertStringContainsString('class=' . $five . '%2C' . $six, $html);
        $this->assertMatchesRegularExpression('#<select[^>]* wire:model.live="exportSection" disabled#', $html);

        $page->call('clearExportStandards');
        $this->assertSame([], $page->get('exportStandards'));
        $this->assertMatchesRegularExpression('#<strong[^>]*>3</strong> students#', $page->html());

        // The file's name says which classes.
        [, $name, , $work] = IdCardExport::build($this->org, 'Delhi Public School', 'student', ['name'], [$five, $six], null, 'all', 'xlsx');
        $this->assertSame('delhi-public-school_students_v-vi_' . now()->format('Y-m-d') . '.xlsx', $name);
        IdCardExport::cleanup($work);
    }

    /** A class picked: only the students ticked are exported (2026-12-27). */
    public function test_students_can_be_ticked_once_a_class_is_picked(): void
    {
        $five = DB::table('standards')->where('name', 'V')->value('id');
        $six  = DB::table('standards')->where('name', 'VI')->value('id');
        foreach (['Meera Das' => 'ADM-3', 'Neel Shah' => 'ADM-4'] as $name => $no) {
            DB::table('student_details')->insert(['organization_id' => $this->org, 'user_id' => $this->login($name), 'full_name' => $name,
                'admission_no' => $no, 'image' => $this->photo(), 'standard_id' => $five]);
        }
        $id = DB::table('student_details')->pluck('id', 'full_name');

        // No class: no list of students. A class: its students, none ticked = all.
        $page = Livewire::test(IdCard::class)->call('openExport')->set('exportType', 'student')
            ->set('exportStatus', 'active')->set('exportPhotos', 'with');
        $this->assertStringNotContainsString('wire:model="exportStudents"', $page->html());
        $page->set('exportStandards', [(string) $five]);
        $html = $page->html();
        foreach (['All Students', 'Zoya Khan', 'Meera Das', 'Neel Shah'] as $see) {
            $this->assertStringContainsString($see, $html);
        }
        $this->assertStringNotContainsString('Another School', $html);   // another school's
        $this->assertMatchesRegularExpression('#<strong[^>]*>3</strong> students#', $html);

        // Two ticked: two to export; another school's student cannot be slipped in.
        $page->set('exportStudents', [(string) $id['Zoya Khan'], (string) $id['Neel Shah'], (string) $id['Another School']]);
        $this->assertSame([(string) $id['Zoya Khan'], (string) $id['Neel Shah']], $page->get('exportStudents'));
        $this->assertMatchesRegularExpression('#<strong[^>]*>2</strong> students#', $page->html());

        // Another class added keeps the ticks; one the filters drop loses its tick.
        $page->set('exportStandards', [(string) $five, (string) $six]);
        $this->assertCount(2, $page->get('exportStudents'));
        $page->set('exportStandards', [(string) $five])->set('exportSection', (string) DB::table('sections')->value('id'));
        $this->assertSame([(string) $id['Zoya Khan']], $page->get('exportStudents'));
        $page->call('clearExportStandards');
        $this->assertSame([], $page->get('exportStudents'));

        // The file: only the ones ticked, and its name says how many.
        $this->withoutMiddleware();
        $url = route('admin.id-card.export.start', ['organization' => $this->org, 'type' => 'student', 'cols' => 'name', 'class' => $five, 'status' => 'active']);
        $this->assertSame(3, $this->postJson($url)->assertOk()->json('people'));
        $this->assertSame(3, $this->postJson($url, ['students' => []])->assertOk()->json('people'));
        $this->assertSame(0, $this->postJson($url, ['students' => [$id['Another School'], $id['Aarav Jain']]])->assertOk()->json('people'));
        $job = $this->postJson($url, ['students' => [(string) $id['Neel Shah'], (string) $id['Zoya Khan']]])->assertOk()->json();
        $this->assertSame(2, $job['people']);

        [$path, $name, , $work] = IdCardExport::build($this->org, 'Delhi Public School', 'student', ['name'], [$five], null, 'all', 'xlsx',
            students: [$id['Neel Shah'], $id['Meera Das']]);
        $this->assertSame('delhi-public-school_students_v_2-students_' . now()->format('Y-m-d') . '.xlsx', $name);
        $names = array_column(IOFactory::load($path)->getActiveSheet()->toArray(), 0);
        $this->assertSame(['Name', 'Meera Das', 'Neel Shah'], $names);
        IdCardExport::cleanup($work);
    }

    public function test_the_file_is_built_in_short_steps_with_progress(): void
    {
        // Two more students with photos: three photos to fetch in all.
        $five = DB::table('standards')->where('name', 'V')->value('id');
        DB::table('student_details')->insert([
            ['organization_id' => $this->org, 'full_name' => 'Meera Das', 'admission_no' => 'ADM-3', 'image' => $this->photo(), 'standard_id' => $five],
            ['organization_id' => $this->org, 'full_name' => 'Neel Shah', 'admission_no' => 'ADM-4', 'image' => $this->photo(), 'standard_id' => $five],
        ]);
        $me = (int) auth()->id();

        $job = IdCardExport::start($this->org, $me, 'Delhi Public School', 'student', ['name', 'photo'], null, null, 'all', 'xlsx');
        $this->assertSame(4, $job['people']);
        $this->assertSame(3, $job['total']);

        // Not ready until the photos and then the sheet have each had a step.
        $this->assertNull(IdCardExport::file($job['id'], $this->org, $me));
        $s = IdCardExport::step($job['id'], $this->org, $me, 0.0);
        $this->assertSame(['done' => 3, 'total' => 3, 'stage' => 'sheet', 'ready' => false], $s);
        $s = IdCardExport::step($job['id'], $this->org, $me, 0.0);
        $this->assertSame(['done' => 3, 'total' => 3, 'stage' => 'ready', 'ready' => true], $s);

        // Someone else's export: neither its steps nor its file.
        $this->assertNull(IdCardExport::step($job['id'], 99, $me));
        $this->assertNull(IdCardExport::file($job['id'], $this->org, $me + 1));
        $this->assertNull(IdCardExport::step('../../etc/passwd', $this->org, $me));

        [$path, , , $work] = IdCardExport::file($job['id'], $this->org, $me);
        $this->assertCount(3, IOFactory::load($path)->getActiveSheet()->getDrawingCollection());
        IdCardExport::cleanup($work);
        $this->assertDirectoryDoesNotExist($work);
    }

    public function test_the_panel_starts_steps_and_fetches_the_file_over_http(): void
    {
        $this->withoutMiddleware();
        $five  = DB::table('standards')->where('name', 'V')->value('id');
        $six   = DB::table('standards')->where('name', 'VI')->value('id');
        $other = DB::table('standards')->insertGetId(['organization_id' => 99, 'name' => 'X', 'order' => 10]);

        $job = $this->postJson(route('admin.id-card.export.start', [
            'organization' => $this->org, 'type' => 'student', 'cols' => 'name,photo,class',
            'class' => "{$five},{$six},{$other}",   // another school's class is left out
        ]))->assertOk()->json();
        $this->assertSame(2, $job['people']);

        $ready = false;
        for ($i = 0; $i < 5 && !$ready; $i++) {
            $ready = $this->postJson($job['step_url'])->assertOk()->json('ready');
        }
        $this->assertTrue($ready);

        $response = $this->get($job['file_url'])->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'idx');
        file_put_contents($file, $response->streamedContent());
        $sheet = IOFactory::load($file)->getActiveSheet();
        $this->assertSame(['Zoya Khan', 'Aarav Jain'], [$sheet->getCell('A2')->getValue(), $sheet->getCell('A3')->getValue()]);
        @unlink($file);

        // Sent once: the folder is cleared after.
        $this->get($job['file_url'])->assertNotFound();
        $this->postJson(str_replace($job['id'], str_repeat('a', 24), $job['step_url']))->assertNotFound();
    }

    public function test_the_sheet_has_the_admission_number_and_a_photo_number_column_reading_it(): void
    {
        [$path, , , $work] = IdCardExport::build($this->org, 'Delhi Public School', 'student',
            IdCardExport::defaults('student'), null, null, 'all', 'xlsx');

        $sheet = IOFactory::load($path)->getActiveSheet();
        $head  = $sheet->rangeToArray('A1:K1')[0];
        $adm   = array_search('Admission No', $head, true);
        $photo = array_search('Photo No', $head, true);
        $this->assertNotFalse($adm);
        $this->assertNotFalse($photo);
        // Photo No sits right after the Photo, and reads the admission number — photo or not.
        $this->assertSame('Photo', $head[$photo - 1]);
        $row2 = $sheet->rangeToArray('A2:K2')[0];
        $row3 = $sheet->rangeToArray('A3:K3')[0];
        $this->assertSame(['Zoya Khan', 'ADM-2', 'ADM-2'], [$row2[1], $row2[$adm], $row2[$photo]]);
        $this->assertSame(['Aarav Jain', 'ADM-1', 'ADM-1'], [$row3[1], $row3[$adm], $row3[$photo]]);
        IdCardExport::cleanup($work);

        // Teachers and staff: their employee ID.
        DB::table('admin_employees')->insert(['organization_id' => $this->org, 'name' => 'Mohan Lal', 'type' => 'management']);
        $staff = IdCardExport::people($this->org, 'employee');
        $this->assertSame([['name' => 'Mohan Lal', 'photo_no' => 'EMP-' . $staff->first()->id]],
            IdCardExport::rows($this->org, 'employee', $staff, ['name', 'photo_no']));
    }

    public function test_a_pick_saved_before_gets_admission_no_and_photo_no_once(): void
    {
        cache()->forever("id-card-export:v2:{$this->org}:student", ['name', 'class', 'photo']);
        $this->assertSame(['name', 'admission_no', 'class', 'photo', 'photo_no'], IdCardExport::savedColumns($this->org, 'student'));

        // Left out after that, they stay out.
        IdCardExport::saveColumns($this->org, 'student', ['name', 'class', 'photo']);
        $this->assertSame(['name', 'class', 'photo'], IdCardExport::savedColumns($this->org, 'student'));
    }

    public function test_active_inactive_or_both(): void
    {
        // Aarav's login is switched off; a student with no login is inactive too.
        $aarav = DB::table('student_details')->where('full_name', 'Aarav Jain')->value('user_id');
        DB::table('users')->where('id', $aarav)->update(['is_active' => 0]);
        $five = DB::table('standards')->where('name', 'V')->value('id');
        DB::table('student_details')->insert(['organization_id' => $this->org, 'full_name' => 'Ira Sen', 'admission_no' => 'ADM-5', 'standard_id' => $five]);

        $names = fn (string $status) => IdCardExport::people($this->org, 'student', null, null, 'all', null, $status)->pluck('full_name')->sort()->values()->all();
        $this->assertSame(['Zoya Khan'], $names('active'));
        $this->assertSame(['Aarav Jain', 'Ira Sen'], $names('inactive'));
        $this->assertSame(['Aarav Jain', 'Ira Sen', 'Zoya Khan'], $names('both'));
        $this->assertSame(1, IdCardExport::count($this->org, 'student', null, null, 'all', 'active'));

        // Staff by their own Active switch.
        DB::table('admin_employees')->insert([
            ['organization_id' => $this->org, 'name' => 'Mohan Lal', 'type' => 'management', 'is_active' => true],
            ['organization_id' => $this->org, 'name' => 'Ramesh', 'type' => 'driver', 'is_active' => false],
        ]);
        $this->assertSame(['Mohan Lal'], IdCardExport::people($this->org, 'employee', status: 'active')->pluck('name')->all());
        $this->assertSame(['Ramesh'], IdCardExport::people($this->org, 'employee', status: 'inactive')->pluck('name')->all());

        // The panel: Active, Inactive or Both changes the count and the file asked for.
        // (Every student with a photo, so With Photo has them all.)
        DB::table('student_details')->whereNull('image')->update(['image' => 'https://cdn.test/p.jpg']);
        $page = Livewire::test(IdCard::class)->call('openExport')->set('exportType', 'student')
            ->set('exportStatus', 'active')->set('exportPhotos', 'with');
        $this->assertMatchesRegularExpression('#<strong[^>]*>1</strong> student\b#', $page->html());
        $page->set('exportStatus', 'inactive');
        $html = $page->html();
        $this->assertMatchesRegularExpression('#<strong[^>]*>2</strong> students#', $html);
        $this->assertStringContainsString('status=inactive', $html);
        $page->set('exportStatus', 'both');
        $this->assertMatchesRegularExpression('#<strong[^>]*>3</strong> students#', $page->html());
        $page->set('exportStatus', 'nonsense');
        $this->assertSame('', $page->get('exportStatus'));
        $this->assertStringNotContainsString('id-card/export', $page->html());

        // Over http, and the file of inactive students says so in its name.
        $this->withoutMiddleware();
        $job = $this->postJson(route('admin.id-card.export.start', [
            'organization' => $this->org, 'type' => 'student', 'cols' => 'name,admission_no', 'status' => 'inactive',
        ]))->assertOk()->json();
        $this->assertSame(2, $job['people']);
        $this->postJson(route('admin.id-card.export.start', ['organization' => $this->org, 'type' => 'student', 'status' => 'nobody']))
            ->assertStatus(422);

        [, $name, , $work] = IdCardExport::build($this->org, 'Delhi Public School', 'student', ['name'], null, null, 'all', 'xlsx', 0, 'inactive');
        $this->assertSame('delhi-public-school_students_all_inactive_' . now()->format('Y-m-d') . '.xlsx', $name);
        IdCardExport::cleanup($work);
    }

    public function test_with_or_without_photo_narrows_the_count_and_the_file(): void
    {
        $names = fn (string $type, string $photo, string $field = 'full_name') => IdCardExport::people($this->org, $type, null, null, 'all', null, 'both', $photo)
            ->map(fn ($p) => $type === 'teacher' ? $p->user->name : $p->{$field})->sort()->values()->all();

        // Students: Zoya has her own photo, Aarav none; a login's photo counts as theirs too.
        $this->assertSame(['Aarav Jain', 'Zoya Khan'], $names('student', ''));
        $this->assertSame(['Zoya Khan'], $names('student', 'with'));
        $this->assertSame(['Aarav Jain'], $names('student', 'without'));
        DB::table('users')->where('name', 'Aarav Jain')->update(['image' => 'https://cdn.test/aarav.jpg']);
        $this->assertSame(['Aarav Jain', 'Zoya Khan'], $names('student', 'with'));
        $this->assertSame([], $names('student', 'without'));
        DB::table('users')->where('name', 'Aarav Jain')->update(['image' => '']);
        $this->assertSame(1, IdCardExport::count($this->org, 'student', null, null, 'all', 'both', 'without'));

        // Teachers by their login's photo; staff by their own.
        $withPic = DB::table('users')->insertGetId(['name' => 'Meena', 'role' => 'teacher', 'organization_id' => $this->org, 'image' => 'https://cdn.test/m.jpg']);
        $noPic   = DB::table('users')->insertGetId(['name' => 'Suresh', 'role' => 'teacher', 'organization_id' => $this->org]);
        DB::table('teacher_details')->insert([['organization_id' => $this->org, 'user_id' => $withPic], ['organization_id' => $this->org, 'user_id' => $noPic]]);
        $this->assertSame(['Meena'], $names('teacher', 'with'));
        $this->assertSame(['Suresh'], $names('teacher', 'without'));
        DB::table('admin_employees')->insert([
            ['organization_id' => $this->org, 'name' => 'Mohan Lal', 'type' => 'management', 'photo' => 'https://cdn.test/ml.jpg'],
            ['organization_id' => $this->org, 'name' => 'Ramesh', 'type' => 'employee', 'photo' => null],
        ]);
        $this->assertSame(['Mohan Lal'], $names('employee', 'with', 'name'));
        $this->assertSame(['Ramesh'], $names('employee', 'without', 'name'));

        // The panel's count follows the pick.
        $page = Livewire::test(IdCard::class)->call('openExport')->set('exportType', 'student')
            ->set('exportStatus', 'both')->set('exportPhotos', 'with');
        $this->assertMatchesRegularExpression('/<strong[^>]*>1<\/strong>\s*student\b/', $page->html());
        $page->set('exportPhotos', 'without');
        $this->assertMatchesRegularExpression('/<strong[^>]*>1<\/strong>\s*student\b/', $page->html());

        // A link that asks neither still has everyone.
        [$path, , , $work] = IdCardExport::build($this->org, 'Delhi Public School', 'student', ['name'], null, null, 'all', 'xlsx');
        $this->assertSame(3, IOFactory::load($path)->getActiveSheet()->getHighestRow()); // the heading and both students
        IdCardExport::cleanup($work);
    }

    public function test_without_photos_the_sheet_has_no_photo_column_and_fetches_none(): void
    {
        // The file: no Photo column, no picture, no photo to fetch, and the plain Excel even if the zip was asked for.
        $me  = (int) auth()->id();
        $job = IdCardExport::start($this->org, $me, 'Delhi Public School', 'student', ['name', 'photo', 'photo_no'], null, null, 'all', 'zip', 'both', 'without');
        $this->assertSame(0, $job['total']);
        while (!IdCardExport::step($job['id'], $this->org, $me)['ready']);
        [$path, $name, $mime, $work] = IdCardExport::file($job['id'], $this->org, $me);
        $this->assertSame('delhi-public-school_students_all_no-photos_' . now()->format('Y-m-d') . '.xlsx', $name);
        $this->assertStringContainsString('spreadsheetml', $mime);
        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame(['Name', 'Photo No'], [$sheet->getCell('A1')->getValue(), $sheet->getCell('B1')->getValue()]);
        $this->assertSame('B', $sheet->getHighestColumn());
        // Only those with no photo: Aarav, not Zoya.
        $this->assertSame(['Aarav Jain', 'ADM-1'], [$sheet->getCell('A2')->getValue(), $sheet->getCell('B2')->getValue()]);
        $this->assertNull($sheet->getCell('A3')->getValue());
        $this->assertCount(0, $sheet->getDrawingCollection());
        IdCardExport::cleanup($work);

        // The panel: no Photo row, no zip, and the link asks for none; the pick keeps its Photo for next time.
        $page = Livewire::test(IdCard::class)->call('openExport')->set('exportType', 'student')
            ->set('exportStatus', 'active')->set('exportFormat', 'zip')->set('exportPhotos', 'without');
        $this->assertSame('xlsx', $page->get('exportFormat'));
        $html = $page->html();
        $this->assertStringContainsString('photos=without', $html);
        $this->assertStringContainsString('format=xlsx', $html);
        $this->assertStringNotContainsString('wire:key="xc-student-photo"', $html);
        $this->assertStringNotContainsString('Excel + photos (.zip)', $html);
        $this->assertStringNotContainsString('%2Cphoto%2C', $html);
        $this->assertContains('photo', $page->get('exportColumns'));
        $page->set('exportFormat', 'zip');
        $this->assertSame('xlsx', $page->get('exportFormat'));

        // ↑ ↓ step over the hidden Photo: Photo No goes before Phone, as shown.
        $page->call('moveExportColumn', 'photo_no', -1);
        $cols = $page->get('exportColumns');
        $this->assertSame(['phone', 'photo'], array_slice($cols, -2));
        $this->assertSame('photo_no', $cols[count($cols) - 3]);

        // With photos again: the Photo row and the zip come back.
        $page->set('exportPhotos', 'with');
        $html = $page->html();
        $this->assertStringContainsString('wire:key="xc-student-photo"', $html);
        $this->assertStringContainsString('Excel + photos (.zip)', $html);

        // Over http.
        $this->withoutMiddleware();
        $job = $this->postJson(route('admin.id-card.export.start', [
            'organization' => $this->org, 'type' => 'student', 'cols' => 'name,photo', 'photos' => 'without', 'format' => 'zip',
        ]))->assertOk()->json();
        $this->assertSame(0, $job['total']);
        $this->postJson(route('admin.id-card.export.start', ['organization' => $this->org, 'type' => 'student', 'photos' => 'some']))
            ->assertStatus(422);
    }
}
