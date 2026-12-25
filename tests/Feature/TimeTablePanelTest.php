<?php

namespace Tests\Feature;

use App\Livewire\Admin\TimeTable;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Timetable: the Periods tab (the school's day: its periods and the lunch
 * break), the create / edit form — a row per period shown by its serial, the
 * teacher, the subject, the sections and the days, with a line under it for
 * the days left over — and the cards as a flat list.
 */
class TimeTablePanelTest extends TestCase
{
    private int $org = 8;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('image')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('organization_id')->nullable();
            $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('organization_id');
            $t->timestamps();
        });
        foreach (['standards', 'sections', 'subjects'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->unsignedBigInteger('organization_id');
                if ($table === 'sections') {
                    $t->unsignedBigInteger('standard_id');
                }
                $t->string('name');
                $t->string('code')->nullable();
                $t->integer('order')->default(0);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }
        Schema::create('section_subjects', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id');
            $t->unsignedBigInteger('section_id');
            $t->unsignedBigInteger('subject_id');
            $t->timestamps();
        });
        Schema::create('standard_subjects', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id');
            $t->unsignedBigInteger('subject_id');
            $t->boolean('is_mandatory')->default(true);
            $t->timestamps();
        });
        Schema::create('teacher_time_tables', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('teacher_detail_id');
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id');
            $t->unsignedBigInteger('section_id');
            $t->unsignedBigInteger('subject_id');
            $t->integer('day_of_week');
            $t->string('start_time')->nullable();
            $t->string('end_time')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('assigned_by')->nullable();
            $t->date('effective_from')->nullable();
            $t->date('effective_to')->nullable();
            $t->timestamps();
        });

        Schema::create('teacher_subjects', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('teacher_detail_id');
            $t->unsignedBigInteger('subject_id');
            $t->unsignedBigInteger('standard_id')->nullable();
            $t->unsignedBigInteger('section_id')->nullable();
            $t->unsignedBigInteger('organization_id');
            $t->timestamps();
        });

        Schema::create('timetable_periods', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->string('type')->default('period');
            $t->unsignedTinyInteger('period_no')->nullable();
            $t->string('start_time');
            $t->string('end_time');
            $t->timestamps();
        });

        Schema::create('timetable_layouts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id');
            $t->unsignedBigInteger('section_id');
            $t->string('layout')->default('simple');
            $t->timestamps();
            $t->unique(['organization_id', 'section_id']);
        });

        config(['app.key' => 'base64:' . base64_encode(str_repeat('g', 32))]);

        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com']);
        $admin->id = 500;
        $admin->organization_id = $this->org;
        $this->actingAs($admin);

        // Class 5 with sections A (1), B (2), C (3); Class 6 with section A (4).
        DB::table('standards')->insert([
            ['id' => 1, 'organization_id' => $this->org, 'name' => 'Class 5', 'order' => 1],
            ['id' => 2, 'organization_id' => $this->org, 'name' => 'Class 6', 'order' => 2],
        ]);
        DB::table('sections')->insert([
            ['id' => 1, 'organization_id' => $this->org, 'standard_id' => 1, 'name' => 'A'],
            ['id' => 2, 'organization_id' => $this->org, 'standard_id' => 1, 'name' => 'B'],
            ['id' => 3, 'organization_id' => $this->org, 'standard_id' => 1, 'name' => 'C'],
            ['id' => 4, 'organization_id' => $this->org, 'standard_id' => 2, 'name' => 'A'],
        ]);
        // Hindi (1) and Maths (2), taught in every section.
        DB::table('subjects')->insert([
            ['id' => 1, 'organization_id' => $this->org, 'name' => 'Hindi'],
            ['id' => 2, 'organization_id' => $this->org, 'name' => 'Maths'],
        ]);
        foreach ([[1, 1], [1, 2], [1, 3], [2, 4]] as [$standard, $section]) {
            foreach ([1, 2] as $subject) {
                DB::table('section_subjects')->insert(['organization_id' => $this->org, 'standard_id' => $standard, 'section_id' => $section, 'subject_id' => $subject]);
            }
        }
        // Teachers Ravi (1) and Sonu (2).
        foreach (['Ravi', 'Sonu'] as $i => $name) {
            DB::table('users')->insert(['id' => $i + 1, 'name' => $name, 'is_active' => 1, 'organization_id' => $this->org]);
            DB::table('teacher_details')->insert(['id' => $i + 1, 'user_id' => $i + 1, 'organization_id' => $this->org]);
        }
    }

    private function period(int $section, int $teacher, int $subject, int $day, string $start = '09:00', string $end = '09:45', int $standard = 1): void
    {
        DB::table('teacher_time_tables')->insert([
            'organization_id' => $this->org, 'standard_id' => $standard, 'section_id' => $section, 'teacher_detail_id' => $teacher,
            'subject_id' => $subject, 'day_of_week' => $day, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'is_active' => 1,
        ]);
    }

    /** A section's periods as "teacher subject day start-end", sorted. */
    private function periods(int $section, int $standard = 1): array
    {
        return DB::table('teacher_time_tables')->where('standard_id', $standard)->where('section_id', $section)->get()
            ->map(fn ($r) => $r->teacher_detail_id . ' ' . $r->subject_id . ' ' . $r->day_of_week . ' ' . substr($r->start_time, 0, 5) . '-' . substr($r->end_time, 0, 5))
            ->sort()->values()->all();
    }

    /** The form, opened on Class 5 · A. */
    private function form()
    {
        return Livewire::test(TimeTable::class)->call('onCreateTimetable')->set('createStandardId', '1')->set('createSectionId', '1');
    }

    private function panel(string $html): string
    {
        return substr($html, strpos($html, 'New Timetable</h2>') ?: strpos($html, 'Edit Timetable</h2>'));
    }

    /** The school's day: three periods — 09:00, 09:45 and, after lunch (10:30–11:00), 11:00. */
    private function day(array $periods = [['09:00', '09:45'], ['09:45', '10:30'], ['11:00', '11:45']], ?array $lunch = ['10:30', '11:00']): void
    {
        DB::table('timetable_periods')->where('organization_id', $this->org)->delete();
        foreach ($periods as $i => [$start, $end]) {
            DB::table('timetable_periods')->insert(['organization_id' => $this->org, 'type' => 'period', 'period_no' => $i + 1, 'start_time' => $start . ':00', 'end_time' => $end . ':00']);
        }
        if ($lunch) {
            DB::table('timetable_periods')->insert(['organization_id' => $this->org, 'type' => 'lunch', 'period_no' => null, 'start_time' => $lunch[0] . ':00', 'end_time' => $lunch[1] . ':00']);
        }
    }

    /** The saved day as "1 09:00-09:45" lines, the lunch break as "lunch 10:30-11:00". */
    private function savedDay(): array
    {
        return DB::table('timetable_periods')->where('organization_id', $this->org)->orderBy('start_time')->get()
            ->map(fn ($r) => ($r->type === 'lunch' ? 'lunch' : $r->period_no) . ' ' . substr($r->start_time, 0, 5) . '-' . substr($r->end_time, 0, 5))
            ->all();
    }

    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    }

    // ───────────────────────── the Periods tab ─────────────────────────

    public function test_periods_is_a_tab_after_teacher_view_with_its_own_add_button(): void
    {
        $page = Livewire::test(TimeTable::class);
        $html = $page->html();

        $this->assertTrue(strpos($html, 'Teacher View') < strpos($html, "setViewMode('periods')"));
        $this->assertStringContainsString('Create Timetable', $html);

        // On the tab, the header's button adds the periods; there is nothing to filter.
        $html = $page->call('setViewMode', 'periods')->assertSet('viewMode', 'periods')->html();
        $this->assertStringContainsString('wire:click="openPeriodPanel"', $html);
        $this->assertStringContainsString('Add Periods', $html);
        $this->assertStringContainsString('No periods added yet.', $html);
        $this->assertStringNotContainsString('Filter by:', $html);
        $this->assertStringNotContainsString('wire:click="onCreateTimetable"', $html);
    }

    public function test_the_periods_are_added_in_a_panel_and_listed(): void
    {
        $page = Livewire::test(TimeTable::class)->call('setViewMode', 'periods')->call('openPeriodPanel')
            ->assertSet('showPeriodPanel', true)->assertSet('periodRows', []);

        // How many periods: that many rows.
        $page->set('periodCount', '3');
        $this->assertCount(3, $page->get('periodRows'));

        // The times are typed as 24-hour; a period starts where the one before it ends…
        $page->set('periodRows.0.start', '9')->set('periodRows.0.end', '945')
            ->assertSet('periodRows.0.start', '09:00')->assertSet('periodRows.0.end', '09:45')
            ->assertSet('periodRows.1.start', '09:45');
        // …or, when that is where the lunch break starts, where the lunch break ends.
        $page->set('lunchStart', '1030')->set('lunchEnd', '11')->set('periodRows.1.end', '1030')
            ->assertSet('periodRows.2.start', '11:00')
            ->set('periodRows.2.end', '1145');

        // An end corrected takes the next period's start with it — unless that was typed to something else.
        $page->set('periodRows.0.end', '0940')->assertSet('periodRows.1.start', '09:40')
            ->set('periodRows.1.start', '0950')->set('periodRows.0.end', '0945')->assertSet('periodRows.1.start', '09:50')
            ->set('periodRows.1.start', '0945');

        $html = $page->html();
        $this->assertStringContainsString('Number of periods', $html);
        $this->assertStringContainsString('wire:model.blur="periodRows.0.start"', $html);
        $this->assertStringContainsString('wire:model.blur="lunchStart"', $html);
        $this->assertStringNotContainsString('type="time"', $html);

        $page->call('savePeriods')->assertSet('showPeriodPanel', false);
        $this->assertSame(['1 09:00-09:45', '2 09:45-10:30', 'lunch 10:30-11:00', '3 11:00-11:45'], $this->savedDay());

        // Listed in order, the lunch break where it falls — a flat list, no table.
        $html = $page->html();
        $list = $this->text(substr($html, strpos($html, '>Periods</h3>')));
        $this->assertStringContainsString('3 periods · Lunch break 10:30 AM – 11:00 AM', $list);
        $this->assertStringContainsString('1 Period 1 09:00 AM – 09:45 AM 45m 2 Period 2 09:45 AM – 10:30 AM 45m Lunch break 10:30 AM – 11:00 AM 30m 3 Period 3 11:00 AM – 11:45 AM 45m', $list);
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringContainsString('Edit Periods', $html);

        // Opened again, it holds what was saved, to be changed.
        $page->call('openPeriodPanel')->assertSet('periodCount', '3')->assertSet('lunchStart', '10:30')
            ->assertSet('periodRows', [['start' => '09:00', 'end' => '09:45'], ['start' => '09:45', 'end' => '10:30'], ['start' => '11:00', 'end' => '11:45']]);

        // Fewer periods: the rows beyond go; more: blank rows are added.
        $page->set('periodCount', '2');
        $this->assertCount(2, $page->get('periodRows'));
        $page->set('periodCount', '40');
        $this->assertCount(TimeTable::MAX_PERIODS, $page->get('periodRows'));
    }

    public function test_periods_that_do_not_make_a_day_are_not_saved(): void
    {
        $page = Livewire::test(TimeTable::class)->call('openPeriodPanel');

        // No periods at all.
        $page->call('savePeriods')->assertSet('showPeriodPanel', true);

        // A row left empty.
        $page->set('periodCount', '2')->set('periodRows.0.start', '0900')->set('periodRows.0.end', '0945')->set('periodRows.1.start', '');
        $this->assertSame([], $page->instance()->periodErrors());           // not an error while it is being filled in
        $this->assertSame([1 => 'Enter its start and end time.'], array_slice($page->instance()->periodErrors(true), 0, null, true));
        $page->call('savePeriods')->assertSet('showPeriodPanel', true);

        // Ends before it starts; starts before the one above ends; not a time.
        $page->set('periodRows.1.start', '1000')->set('periodRows.1.end', '0950');
        $this->assertSame('It has to end after it starts.', $page->instance()->periodErrors()[1]);
        $page->set('periodRows.1.start', '0930')->set('periodRows.1.end', '1015');
        $this->assertSame('It starts before period 1 ends.', $page->instance()->periodErrors()[1]);
        $page->set('periodRows.1.start', '2575');
        $this->assertStringContainsString('Not a time.', $page->instance()->periodErrors()[1]);
        $this->assertStringContainsString('Not a time.', $page->html());

        // The lunch break may not run into a period.
        $page->set('periodRows.1.start', '0945')->set('periodRows.1.end', '1030')->set('lunchStart', '1015')->set('lunchEnd', '1045');
        $this->assertSame(['lunch' => 'It runs into period 2.'], $page->instance()->periodErrors());
        $page->call('savePeriods')->assertSet('showPeriodPanel', true);
        $this->assertSame([], $this->savedDay());

        // Without a lunch break it is still a day.
        $page->set('lunchStart', '')->set('lunchEnd', '')->call('savePeriods')->assertSet('showPeriodPanel', false);
        $this->assertSame(['1 09:00-09:45', '2 09:45-10:30'], $this->savedDay());
    }

    public function test_a_period_whose_time_changes_takes_its_classes_along(): void
    {
        $this->day();
        $this->period(1, 1, 1, 1);                             // period 1
        $this->period(1, 2, 2, 1, '09:45', '10:30');           // period 2
        $this->period(4, 2, 2, 2, '09:00', '09:45', 2);        // period 1, another class
        $this->period(1, 1, 1, 3, '14:00', '14:40');           // not a period

        // Period 1 now ends at 09:40, and period 2 runs 09:40 – 10:20.
        Livewire::test(TimeTable::class)->call('openPeriodPanel')
            ->set('periodRows.0.end', '0940')->set('periodRows.1.start', '0940')->set('periodRows.1.end', '1020')
            ->call('savePeriods')->assertSet('showPeriodPanel', false);

        $this->assertSame(['1 09:00-09:40', '2 09:40-10:20', 'lunch 10:30-11:00', '3 11:00-11:45'], $this->savedDay());
        $this->assertSame(['1 1 1 09:00-09:40', '1 1 3 14:00-14:40', '2 2 1 09:40-10:20'], $this->periods(1));
        $this->assertSame(['2 2 2 09:00-09:40'], $this->periods(4, 2));
    }

    // ───────────────────────── the form ─────────────────────────

    public function test_the_form_is_a_row_a_period_shown_by_its_serial(): void
    {
        $this->day();
        $page = $this->form();
        $rows = $page->get('scheduleRows');

        // A row for each period, in order; nothing chosen; the whole week.
        $this->assertSame([1, 2, 3], array_column($rows, 'period'));
        $this->assertSame(['09:00', '09:45'], [$rows[0]['start_time'], $rows[0]['end_time']]);
        $this->assertCount(1, $rows[0]['parts']);
        $this->assertSame(['', '', [], [1, 2, 3, 4, 5, 6]], [$rows[0]['parts'][0]['teacher_id'], $rows[0]['parts'][0]['subject_id'], $rows[0]['parts'][0]['sections'], $rows[0]['parts'][0]['days']]);

        $panel = $this->panel($page->html());

        // The serial, then the teacher, the subject, the sections and the days.
        $head = $this->text(substr($panel, strpos($panel, 'uppercase tracking-wider">'), 700));
        $this->assertStringContainsString('> Period Teacher Subject Section Days', $head);
        $teacher = strpos($panel, 'scheduleRows.0.parts.0.teacher_id');
        $subject = strpos($panel, 'scheduleRows.0.parts.0.subject_id');
        $section = strpos($panel, 'scheduleRows.0.parts.0.sections');
        $days    = strpos($panel, 'scheduleRows.0.parts.0.days');
        $this->assertTrue($teacher < $subject && $subject < $section && $section < $days);

        // Only the serial: no time in the form, and none to type.
        foreach (['09:00', '09:45', '11:45', 'start_time', 'type="time"', '<table'] as $absent) {
            $this->assertStringNotContainsString($absent, $panel);
        }
        $this->assertStringContainsString('Lunch break', $panel);
        $this->assertStringContainsString('All days', $panel);
    }

    public function test_a_class_with_one_section_has_no_section_field(): void
    {
        $this->day();

        $one = Livewire::test(TimeTable::class)->call('onCreateTimetable')->set('createStandardId', '2')->set('createSectionId', '4');
        $panel = $this->panel($one->html());
        $this->assertStringContainsString('scheduleRows.0.parts.0.teacher_id', $panel);
        $this->assertStringNotContainsString('scheduleRows.0.parts.0.sections', $panel);
        $this->assertStringContainsString('> Period Teacher Subject Days', $this->text(substr($panel, strpos($panel, 'uppercase tracking-wider">'), 700)));

        // More than one: the field is there, this section in it and the others to tick.
        $panel = $this->panel($this->form()->html());
        $this->assertStringContainsString('wire:model.live="scheduleRows.0.parts.0.sections"', $panel);
        $this->assertSame(['B', 'C'], array_column($this->form()->instance()->otherSections(), 'name'));
    }

    public function test_days_left_over_open_a_line_under_the_period(): void
    {
        $this->day();
        $page = $this->form()->set('scheduleRows.0.parts.0.teacher_id', 1)->set('scheduleRows.0.parts.0.subject_id', 1);

        // The whole week: no line under it.
        $this->assertCount(1, $page->get('scheduleRows.0.parts'));

        // Mon–Wed only: Thu–Sat are left, and a line opens under it holding them.
        $page->set('scheduleRows.0.parts.0.days', ['1', '2', '3']);
        $this->assertCount(2, $page->get('scheduleRows.0.parts'));
        $this->assertSame([4, 5, 6], $page->get('scheduleRows.0.parts.1.days'));
        $panel = $this->panel($page->html());
        $under = substr($panel, strpos($panel, 'wire:key="row-0-part-1"'));
        $under = substr($under, 0, strpos($under, 'wire:key="row-1"'));
        $teacher = strpos($under, 'scheduleRows.0.parts.1.teacher_id');
        $subject = strpos($under, 'scheduleRows.0.parts.1.subject_id');
        $section = strpos($under, 'scheduleRows.0.parts.1.sections');
        $this->assertTrue($teacher !== false && $teacher < $subject && $subject < $section);
        $this->assertStringContainsString('Thu, Fri, Sat', $under);

        // Its teacher and subject chosen, it still holds the days left.
        $page->set('scheduleRows.0.parts.1.teacher_id', 2)->set('scheduleRows.0.parts.1.subject_id', 2);
        $this->assertSame([4, 5, 6], $page->get('scheduleRows.0.parts.1.days'));

        // Sat unticked there: one more line, for Sat.
        $page->set('scheduleRows.0.parts.1.days', ['4', '5']);
        $this->assertCount(3, $page->get('scheduleRows.0.parts'));
        $this->assertSame([6], $page->get('scheduleRows.0.parts.2.days'));

        // The first line takes Thu back: it leaves the line under it.
        $page->set('scheduleRows.0.parts.0.days', ['1', '2', '3', '4']);
        $this->assertSame([5], $page->get('scheduleRows.0.parts.1.days'));
        $this->assertSame([6], $page->get('scheduleRows.0.parts.2.days'));

        // Saved, each line is its own periods, at the period's time; a line left blank is nothing.
        $page->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame([
            '1 1 1 09:00-09:45', '1 1 2 09:00-09:45', '1 1 3 09:00-09:45', '1 1 4 09:00-09:45',
            '2 2 5 09:00-09:45',
        ], $this->periods(1));

        // The whole week again: the lines under it go.
        $again = Livewire::test(TimeTable::class)->call('onEditSection', 1, 1)->set('scheduleRows.0.parts.0.days', ['1', '2', '3', '4', '5', '6']);
        $this->assertCount(1, $again->get('scheduleRows.0.parts'));
    }

    public function test_edit_brings_each_period_back_with_its_lines(): void
    {
        $this->day();
        foreach ([1, 2, 3] as $day) $this->period(1, 1, 1, $day);
        foreach ([4, 5] as $day) $this->period(1, 2, 2, $day);
        $this->period(1, 2, 2, 1, '11:00', '11:45');

        $page = Livewire::test(TimeTable::class)->call('onEditSection', 1, 1)->assertSet('open', true)->assertSet('isEdit', true);
        $rows = $page->get('scheduleRows');

        $this->assertSame([1, 2, 3], array_column($rows, 'period'));
        $this->assertSame([[1, 1, [1, 2, 3]], [2, 2, [4, 5]]], array_map(fn ($p) => [$p['subject_id'], $p['teacher_id'], $p['days']], array_slice($rows[0]['parts'], 0, 2)));
        $this->assertSame(['', [6]], [$rows[0]['parts'][2]['teacher_id'], $rows[0]['parts'][2]['days']]);   // Sat is left: a line is offered for it
        $this->assertSame(['', [1, 2, 3, 4, 5, 6]], [$rows[1]['parts'][0]['teacher_id'], $rows[1]['parts'][0]['days']]);   // period 2 is free
        $this->assertSame([2, [1]], [$rows[2]['parts'][0]['teacher_id'], $rows[2]['parts'][0]['days']]);

        // Saved untouched, the timetable is as it was.
        $before = $this->periods(1);
        $page->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame($before, $this->periods(1));
    }

    public function test_a_teacher_busy_in_another_class_stops_the_save(): void
    {
        $this->day();
        $this->period(4, 1, 1, 1, '09:00', '09:45', 2);   // Ravi is in Class 6 A on Monday in period 1
        $this->period(4, 1, 1, 1, '09:45', '10:30', 2);   // and in period 2

        $page = $this->form()->set('scheduleRows.0.parts.0.teacher_id', 1)->set('scheduleRows.0.parts.0.subject_id', 1);

        $this->assertSame('Busy with Class 6 A (Mon)', $page->instance()->getPartConflict(0, 0));
        $this->assertStringContainsString('Busy with Class 6 A (Mon)', $this->panel($page->html()));
        $page->call('onSaveTimetable')->assertSet('open', true);
        $this->assertSame([], $this->periods(1));

        // The period after the one he is busy in is not "busy" (they only touch)…
        $this->assertNull($page->set('scheduleRows.2.parts.0.teacher_id', 1)->instance()->getPartConflict(2, 0));
        $page->set('scheduleRows.2.parts.0.teacher_id', '');

        // …and on the days he is free, it saves.
        $page->set('scheduleRows.0.parts.0.days', ['2', '3'])->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame(['1 1 2 09:00-09:45', '1 1 3 09:00-09:45'], $this->periods(1));
    }

    // ───────────────────────── sections of the class ─────────────────────────

    public function test_a_section_ticked_gets_the_same_teacher_subject_and_time(): void
    {
        $this->day();
        $page = $this->form()->set('scheduleRows.0.parts.0.teacher_id', 1)->set('scheduleRows.0.parts.0.subject_id', 1)
            ->set('scheduleRows.0.parts.0.days', ['1', '2']);

        // B ticked: the teacher taking A and B together is not "busy", and both get the period.
        $page->set('scheduleRows.0.parts.0.sections', ['2']);
        $this->assertNull($page->instance()->getPartConflict(0, 0));
        $this->assertStringContainsString('A &amp; B', $this->panel($page->html()));
        $page->call('onSaveTimetable')->assertSet('open', false);

        $this->assertSame(['1 1 1 09:00-09:45', '1 1 2 09:00-09:45'], $this->periods(1));
        $this->assertSame(['1 1 1 09:00-09:45', '1 1 2 09:00-09:45'], $this->periods(2));
        $this->assertSame([], $this->periods(3));

        // Adding B's timetable, the period is there already — and it knows it is shared with A.
        $b = Livewire::test(TimeTable::class)->call('onCreateTimetable')->set('createStandardId', '1')->set('createSectionId', '2')->assertSet('isEdit', true);
        $this->assertSame([1, 1, [1], [1, 2]], [$b->get('scheduleRows.0.parts.0.teacher_id'), $b->get('scheduleRows.0.parts.0.subject_id'), $b->get('scheduleRows.0.parts.0.sections'), $b->get('scheduleRows.0.parts.0.days')]);
        $this->assertNull($b->instance()->getPartConflict(0, 0));
        $a = Livewire::test(TimeTable::class)->call('onEditSection', 1, 1);
        $this->assertSame([2], $a->get('scheduleRows.0.parts.0.sections'));

        // A change is carried to the other section: Sonu, and Maths.
        $a->set('scheduleRows.0.parts.0.teacher_id', 2)->set('scheduleRows.0.parts.0.subject_id', 2)->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame(['2 2 1 09:00-09:45', '2 2 2 09:00-09:45'], $this->periods(1));
        $this->assertSame(['2 2 1 09:00-09:45', '2 2 2 09:00-09:45'], $this->periods(2));

        // The line for the days left has its own sections: Wed–Sat with Ravi, in C too.
        Livewire::test(TimeTable::class)->call('onEditSection', 1, 1)
            ->set('scheduleRows.0.parts.1.teacher_id', 1)->set('scheduleRows.0.parts.1.subject_id', 1)->set('scheduleRows.0.parts.1.sections', ['3'])
            ->call('onSaveTimetable')->assertSet('open', false);
        $this->assertCount(6, $this->periods(1));
        $this->assertSame(['2 2 1 09:00-09:45', '2 2 2 09:00-09:45'], $this->periods(2));
        $this->assertSame(['1 1 3 09:00-09:45', '1 1 4 09:00-09:45', '1 1 5 09:00-09:45', '1 1 6 09:00-09:45'], $this->periods(3));

        // B taken off the first line: B loses the period; A and C keep theirs.
        Livewire::test(TimeTable::class)->call('onEditSection', 1, 1)->set('scheduleRows.0.parts.0.sections', [])
            ->call('onSaveTimetable')->assertSet('open', false);
        $this->assertCount(6, $this->periods(1));
        $this->assertSame([], $this->periods(2));
        $this->assertCount(4, $this->periods(3));
    }

    public function test_a_section_that_already_has_something_at_that_time_is_not_overwritten(): void
    {
        $this->day();
        $this->period(2, 2, 2, 1);   // B has Maths with Sonu on Monday in period 1

        $page = $this->form()->set('scheduleRows.0.parts.0.teacher_id', 1)->set('scheduleRows.0.parts.0.subject_id', 1)
            ->set('scheduleRows.0.parts.0.days', ['1'])->set('scheduleRows.0.parts.0.sections', ['2']);

        $this->assertSame('B already has Maths at this time (Mon)', $page->instance()->getShareConflict(0));
        $this->assertStringContainsString('B already has Maths at this time (Mon)', $this->panel($page->html()));

        $page->call('onSaveTimetable')->assertSet('open', true);
        $this->assertSame([], $this->periods(1));
        $this->assertSame(['2 2 1 09:00-09:45'], $this->periods(2));

        // On a day B is free, it goes through.
        $page->set('scheduleRows.0.parts.0.days', ['2'])->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame(['1 1 2 09:00-09:45'], $this->periods(1));
        $this->assertSame(['1 1 2 09:00-09:45', '2 2 1 09:00-09:45'], $this->periods(2));
    }

    // ───────────────────────── timetables made before the periods ─────────────────────────

    public function test_a_time_that_is_not_a_period_is_kept_and_can_be_taken_off(): void
    {
        $this->day();
        $this->period(1, 1, 1, 1);                         // period 1
        $this->period(1, 2, 2, 2, '14:00', '14:40');       // a time of its own

        $page = Livewire::test(TimeTable::class)->call('onEditSection', 1, 1);
        $rows = $page->get('scheduleRows');
        $this->assertSame([1, 2, 3, null], array_column($rows, 'period'));
        $this->assertSame(['14:00', '14:40', 2, [2]], [$rows[3]['start_time'], $rows[3]['end_time'], $rows[3]['parts'][0]['teacher_id'], $rows[3]['parts'][0]['days']]);
        $this->assertStringContainsString("14:00 – 14:40 · not one of the school's periods", html_entity_decode($this->panel($page->html()), ENT_QUOTES));

        // Saved untouched, it stays.
        $page->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame(['1 1 1 09:00-09:45', '2 2 2 14:00-14:40'], $this->periods(1));

        // Taken off, it goes; a period cannot be taken off.
        Livewire::test(TimeTable::class)->call('onEditSection', 1, 1)->call('removeRow', 0)->call('removeRow', 3)
            ->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame(['1 1 1 09:00-09:45'], $this->periods(1));
    }

    public function test_without_periods_the_form_asks_for_them_first(): void
    {
        $page = $this->form();
        $this->assertSame([], $page->get('scheduleRows'));
        $panel = $this->panel($page->html());
        $this->assertStringContainsString('periods are not added yet', $panel);
        $this->assertStringContainsString('wire:click="goAddPeriods"', $panel);

        $page->call('onSaveTimetable')->assertSet('open', true);

        // Over to the Periods tab, its panel open.
        $page->call('goAddPeriods')->assertSet('open', false)->assertSet('viewMode', 'periods')->assertSet('showPeriodPanel', true);

        // A timetable made before the periods is still shown and edited, by its times.
        $this->period(1, 1, 1, 1, '08:00', '08:40');
        $old = Livewire::test(TimeTable::class)->call('onEditSection', 1, 1)->assertSet('open', true);
        $this->assertSame([null], array_column($old->get('scheduleRows'), 'period'));
        $old->set('scheduleRows.0.parts.0.teacher_id', 2)->call('onSaveTimetable')->assertSet('open', false);
        $this->assertSame(['2 1 1 08:00-08:40'], $this->periods(1));
    }

    // ───────────────────────── the week ─────────────────────────

    public function test_the_timetable_is_one_week_a_column_a_day_and_a_row_a_period(): void
    {
        $this->day();
        foreach ([1, 2, 3] as $day) $this->period(1, 1, 1, $day);
        foreach ([4, 5] as $day) $this->period(1, 2, 2, $day);
        $this->period(1, 2, 2, 4, '11:00', '11:45');
        DB::table('users')->where('id', 1)->update(['image' => 'https://cdn.example/ravi.jpg']);

        $html = Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '1')->html();
        $card = substr($html, strpos($html, 'Class 5 · A</h3>'));
        $text = $this->text($card);

        // Weekly is the chip before the days, on while no day is picked.
        $this->assertMatchesRegularExpression('/<button wire:click="showWeek" aria-pressed="true"[^>]*>.*?Weekly\s*<\/button>(\s*<!--.*?-->)*\s*<button wire:click="toggleFilterDay\(1\)"/s', $html);

        $this->assertStringContainsString('2 periods · Monday to Saturday', $text);
        $this->assertStringContainsString('Period Monday Tuesday Wednesday Thursday Friday Saturday', $text);
        // A row a period of the school's day, a cell a day: the subject and the
        // teacher as text; the lunch break across the week.
        $this->assertStringContainsString('Period 1 09:00 – 09:45 Hindi Ravi Hindi Ravi Hindi Ravi S Maths Sonu S Maths Sonu — '
            . 'Period 2 09:45 – 10:30 — — — — — — Lunch break, 10:30 – 11:00 '
            . 'Period 3 11:00 – 11:45 — — — S Maths Sonu — —', $text);
        // The teacher's photo beside the two lines (initials without one).
        $this->assertSame(3, substr_count($card, '<img class="tt-avi" src="https://cdn.example/ravi.jpg"'));
        $this->assertStringNotContainsString('--tt-bg', $card);
        $this->assertStringContainsString('role="table"', $card);
        // Edit keeps the week (no panel); Delete and Print as before.
        $this->assertStringContainsString('wire:click="startEditing"', $html);
        $this->assertStringNotContainsString('wire:click="onEditSection(', $html);
        $this->assertStringContainsString('wire:click="onDeleteSection(1, 1)"', $html);
        $this->assertStringContainsString('title="Print"', $html);

        // A day picked: that day's column alone; Weekly brings the week back.
        $page = Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '1')->call('toggleFilterDay', 4);
        $text = $this->text(substr($page->html(), strpos($page->html(), 'Class 5 · A</h3>')));
        $this->assertStringContainsString('2 periods · Thu Period Thursday Period 1 09:00 – 09:45 S Maths Sonu Period 2', $text);
        $this->assertStringNotContainsString('Monday', $text);
        $this->assertStringContainsString('aria-pressed="false"', $page->html());
        $page->call('showWeek')->assertSet('filterDays', []);
    }

    public function test_a_teachers_week_shows_the_class_in_each_cell_and_free_periods(): void
    {
        $this->day();
        foreach ([4, 5] as $day) $this->period(1, 2, 2, $day);
        $this->period(4, 2, 1, 1, '11:00', '11:45', 2);

        $html = Livewire::test(TimeTable::class)->call('setViewMode', 'teacher')->set('filterTeacher', '2')->html();
        $text = $this->text(substr($html, strpos($html, 'Sonu</h3>')));

        // One card for the teacher's week, the class beside each subject.
        $this->assertStringContainsString('Sonu 3 periods a week · Monday to Saturday', $text);
        $this->assertStringContainsString('Period 1 09:00 – 09:45 Free Free Free Maths Class 5 · A Maths Class 5 · A Free', $text);
        $this->assertStringContainsString('Lunch break, 10:30 – 11:00 Period 3 11:00 – 11:45 Hindi Class 6 · A Free', $text);
        $this->assertSame(1, substr_count($html, 'data-tt-week'));
        // Editing a class's timetable is the Class View's: none on the teacher's card.
        $this->assertStringNotContainsString('wire:click="onEditSection(', $html);
        $this->assertStringNotContainsString('wire:click="startEditing"', $html);
        $this->assertStringContainsString('title="Download"', $html);
    }

    public function test_a_school_with_no_periods_set_sees_its_timetable_as_before(): void
    {
        foreach ([1, 2, 3] as $day) $this->period(1, 1, 1, $day);
        $this->period(1, 2, 2, 4, '10:00', '10:45');

        $html = Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '1')->html();
        $text = $this->text(substr($html, strpos($html, 'Class 5 · A</h3>')));

        // The times numbered as they come.
        $this->assertStringContainsString('Period 1 09:00 – 09:45 R Hindi Ravi R Hindi Ravi R Hindi Ravi — — — Period 2 10:00 – 10:45 — — — S Maths Sonu — —', $text);
        $this->assertStringNotContainsString('Lunch break', $text);
    }

    // ───────────────────────── editing in the week itself ─────────────────────────

    /** Class 5 · A's week, open in Class View. */
    private function week()
    {
        return Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '1');
    }

    /** What the editing panel works from: its cells by key, the subjects, the teachers, who teaches what, who is where. */
    private function editor(string $html): array
    {
        $this->assertSame(1, preg_match('/data-tt-editor data-tt="([^"]*)"/', $html, $m));
        $d = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
        $this->assertIsArray($d);
        $d['cells'] = array_column($d['cells'], null, 'key');
        // Every cell of the panel's data has its button on the page, and no other.
        preg_match_all('/data-tt-cell="([^"]+)"/', $html, $b);
        $this->assertEqualsCanonicalizing(array_keys($d['cells']), $b[1]);
        return $d;
    }

    public function test_the_panel_lists_who_teaches_the_subject_and_keeps_what_is_picked_until_save(): void
    {
        $this->day();
        // Sonu is given Hindi (Teachers → Subjects); Ravi takes Class 6's own "HINDI" in its timetable.
        DB::table('subjects')->insert(['id' => 9, 'organization_id' => $this->org, 'name' => 'HINDI']);
        DB::table('teacher_subjects')->insert(['teacher_detail_id' => 2, 'subject_id' => 1, 'organization_id' => $this->org]);
        $this->period(4, 1, 9, 6, '09:00', '09:45', 2);
        // Another school's teacher of Hindi is not one of them.
        DB::table('teacher_subjects')->insert(['teacher_detail_id' => 77, 'subject_id' => 1, 'organization_id' => 99]);
        DB::table('users')->where('id', 1)->update(['image' => 'https://cdn.example/ravi.jpg']);

        $html = $this->week()->call('startEditing')->html();
        $d    = $this->editor($html);
        $this->assertEqualsCanonicalizing([1, 2], $d['teaches'][1]);
        $this->assertSame([], $d['teaches'][2]);
        $this->assertSame(['Ravi' => 'https://cdn.example/ravi.jpg', 'Sonu' => null], array_column($d['teachers'], 'image', 'name'));
        $this->assertSame(\App\Support\SubjectIcons::color('Hindi'), $d['subjects'][0]['color']);
        // A day at a time, so the next empty period is the one below.
        $this->assertSame(['1|09:00|09:45', '1|09:45|10:30', '1|11:00|11:45', '2|09:00|09:45'], array_slice(array_keys($d['cells']), 0, 4));
        $this->assertSame('Monday · Period 2', $d['cells']['1|09:45|10:30']['name']);
        // A refresh of the page leaves the panel, and what is picked in it, alone.
        $this->assertStringContainsString('wire:ignore data-tt-editor', $html);
    }

    public function test_edit_keeps_the_week_with_a_panel_for_each_subject_and_teacher(): void
    {
        $this->day();
        $this->period(1, 1, 1, 1);   // A: Hindi with Ravi, Monday period 1

        $page = $this->week()->call('startEditing')->assertSet('editing', true)->assertSet('open', false);
        $html = $page->html();
        $this->assertStringNotContainsString('Edit Timetable</h2>', $html);   // no slide-in panel
        $this->assertStringContainsString('data-tt-week', $html);
        // 3 periods × 6 days, each with the subject and the teacher it has.
        $d = $this->editor($html);
        $this->assertCount(18, $d['cells']);
        $this->assertSame([1, 1], [$d['cells']['1|09:00|09:45']['s'], $d['cells']['1|09:00|09:45']['t']]);
        $this->assertSame([0, 0], [$d['cells']['2|09:00|09:45']['s'], $d['cells']['2|09:00|09:45']['t']]);
        $this->assertSame(['Hindi', 'Maths'], array_column($d['subjects'], 'name'));
        $this->assertSame(['Ravi', 'Sonu'], array_column($d['teachers'], 'name'));
        $this->assertStringContainsString('Save', $this->text($html));
        $page->call('cancelEditing')->assertSet('editing', false);
    }

    public function test_what_is_picked_in_the_week_is_saved_together(): void
    {
        $this->day();
        $this->period(1, 1, 1, 1);   // A: Hindi with Ravi, Monday period 1
        $this->period(1, 1, 1, 3);   // and on Wednesday

        // Monday's teacher changed to Sonu; Tuesday period 2 filled: Maths with Ravi.
        $this->week()->call('startEditing')
            ->call('saveCells', ['1|09:00|09:45' => ['teacher_id' => '2'], '2|09:45|10:30' => ['subject_id' => '2', 'teacher_id' => '1']])
            ->assertReturned(true)->assertSet('editing', true);
        $this->assertSame(['1 1 3 09:00-09:45', '1 2 2 09:45-10:30', '2 1 1 09:00-09:45'], $this->periods(1));

        // Only a subject picked: not saved, and still editing.
        $this->week()->call('startEditing')->call('saveCells', ['4|09:00|09:45' => ['subject_id' => '1']])->assertReturned(false)->assertSet('editing', true);
        $this->assertCount(3, $this->periods(1));

        // No subject and no teacher: a free period.
        $this->week()->call('startEditing')->call('saveCells', ['3|09:00|09:45' => ['subject_id' => '', 'teacher_id' => '']]);
        $this->assertSame(['1 2 2 09:45-10:30', '2 1 1 09:00-09:45'], $this->periods(1));

        // A time that is neither a period nor the class's own is not taken.
        $this->week()->call('startEditing')->call('saveCells', ['5|07:00|07:30' => ['subject_id' => '1', 'teacher_id' => '1']]);
        $this->assertSame(['1 2 2 09:45-10:30', '2 1 1 09:00-09:45'], $this->periods(1));
    }

    public function test_create_timetable_picks_the_class_and_section_then_opens_the_week_to_fill(): void
    {
        $this->day();

        // The header's button: a small box for the class and the section — not the slide-in panel.
        $page = Livewire::test(TimeTable::class);
        $this->assertStringContainsString('wire:click="startCreate"', $page->html());
        $page->call('startCreate')->assertSet('showPick', true)->assertSet('open', false);
        $this->assertStringContainsString('data-tt-pick', $page->html());

        // Class 6 has one section: it is picked with the class.
        $page->set('pickClass', '2')->assertSet('pickSection', '4');
        $page->set('pickClass', '1')->assertSet('pickSection', '')->set('pickSection', '2')->call('openPicked')
            ->assertSet('showPick', false)->assertSet('editing', true)->assertSet('filterClass', '1')->assertSet('filterSection', '2');

        // The empty week, every cell to fill.
        $html = $page->html();
        $this->assertStringContainsString('Class 5 · B</h3>', $html);
        $this->assertStringContainsString('New timetable', $html);
        $this->assertCount(18, $this->editor($html)['cells']);

        $page->call('saveCells', ['1|09:00|09:45' => ['subject_id' => '1', 'teacher_id' => '1'], '2|09:45|10:30' => ['subject_id' => '2', 'teacher_id' => '2']])
            ->assertReturned(true)->assertSet('editing', true);
        $this->assertSame(['1 1 1 09:00-09:45', '2 2 2 09:45-10:30'], $this->periods(2));

        // Cancelled before anything is saved: back to "no timetable yet".
        $empty = Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '3')->call('startEditing')->assertSet('editing', true);
        $this->assertStringContainsString('data-tt-editor', $empty->html());
        $this->assertStringContainsString('No timetable entries yet.', $empty->call('cancelEditing')->html());
    }

    /** The week card's wire:key — the page keeps a card (and what is picked in its dropdowns) only while it is the same. */
    private function weekKey(string $html): string
    {
        $this->assertSame(1, preg_match('/data-tt-week\s+wire:key="([^"]+)"/', $html, $m));
        return $m[1];
    }

    public function test_create_timetable_right_after_a_save_opens_a_fresh_week_for_the_next_class(): void
    {
        $this->day();

        // Class 5 · B made and saved: the grid stays open (2026-12-20).
        $page = Livewire::test(TimeTable::class)->call('startCreate')->set('pickClass', '1')->set('pickSection', '2')->call('openPicked');
        $page->call('saveCells', ['1|09:00|09:45' => ['subject_id' => '1', 'teacher_id' => '1']])->assertReturned(true)->assertSet('editing', true);
        $saved = $this->weekKey($page->html());
        $this->assertSame('tt-week-c1-2-weekly', $saved);

        // Create Timetable again, Class 6 · A: another card, its dropdowns with nothing picked —
        // the same card was kept before and showed Class 5's subjects and teachers on Class 6.
        $page->call('startCreate')->set('pickClass', '2')->call('openPicked')->assertSet('filterSection', '4')->assertSet('editing', true);
        $html = $page->html();
        $this->assertStringContainsString('Class 6 · A</h3>', $html);
        $this->assertSame('tt-week-c2-4-weekly', $this->weekKey($html));
        $this->assertSame([0], array_values(array_unique(array_merge(array_column($this->editor($html)['cells'], 's'), array_column($this->editor($html)['cells'], 't')))));

        // The same section in the other type is a fresh card too; the same section and type keeps its card.
        $this->assertSame('tt-week-c2-4-simple', $this->weekKey($page->call('startCreate')->set('pickLayout', 'simple')->call('openPicked')->html()));
        $this->assertSame('tt-week-c2-4-simple', $this->weekKey($page->call('startCreate')->call('openPicked')->html()));
        // Teacher View: the teacher's own card.
        $this->assertSame('tt-week-t1', $this->weekKey($page->call('setViewMode', 'teacher')->set('filterTeacher', '1')->html()));
    }

    public function test_the_subject_dropdown_offers_only_the_picked_sections_subjects(): void
    {
        $this->day();
        // English (3) is Class 6 · A's only; Science (4) is linked to Class 5 itself, no section.
        DB::table('subjects')->insert([
            ['id' => 3, 'organization_id' => $this->org, 'name' => 'English'],
            ['id' => 4, 'organization_id' => $this->org, 'name' => 'Science'],
        ]);
        DB::table('section_subjects')->insert(['organization_id' => $this->org, 'standard_id' => 2, 'section_id' => 4, 'subject_id' => 3]);
        DB::table('standard_subjects')->insert(['organization_id' => $this->org, 'standard_id' => 1, 'subject_id' => 4]);
        $names = fn ($page) => array_column($page->viewData('editSubjects'), 'name');
        $editC = fn () => Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '3')->call('startEditing');

        // Class 5 · A: its own Hindi and Maths — not Class 6's English.
        $this->assertSame(['Hindi', 'Maths'], $names($this->week()->call('startEditing')));

        // A section with none of its own: its class's subjects, never the whole school's.
        DB::table('section_subjects')->where('section_id', 3)->delete();
        $this->assertSame(['Science'], $names($editC()));

        // Nothing for the class either: no subjects offered, and the card says so.
        DB::table('standard_subjects')->delete();
        $none = $editC();
        $this->assertSame([], $names($none));
        $this->assertStringContainsString('No subjects in this section yet', $none->html());
        $this->assertSame([], $this->editor($none->html())['subjects']);
    }

    public function test_create_timetable_without_periods_asks_for_them_first(): void
    {
        Livewire::test(TimeTable::class)->call('startCreate')->assertSet('showPick', false)
            ->assertSet('viewMode', 'periods')->assertSet('showPeriodPanel', true);
    }

    public function test_a_teacher_may_take_two_sections_of_a_class_but_not_two_classes_at_once(): void
    {
        $this->day();
        $this->period(4, 1, 1, 2, '09:00', '09:45', 2);   // Ravi: Class 6 A, Tuesday period 1
        $this->period(2, 2, 2, 3);                        // Sonu: Class 5 B, Wednesday period 1
        $this->period(1, 1, 2, 1);                        // A: Maths with Ravi, Monday period 1

        $d = $this->editor($this->week()->call('startEditing')->html());
        // In the panel: Ravi busy in Class 6 · A on Tuesday (cannot be picked); Sonu with B on Wednesday (can).
        $this->assertSame([1 => ['clash' => 'Class 6 · A']], $d['where']['2|09:00|09:45']);
        $this->assertSame([2 => ['with' => 'B']], $d['where']['3|09:00|09:45']);
        $this->assertCount(2, $d['where']);

        // Ravi on Tuesday period 1 is refused; Sonu on Wednesday period 1 is saved.
        $this->week()->call('startEditing')->call('saveCells', ['2|09:00|09:45' => ['subject_id' => '1', 'teacher_id' => '1']])->assertReturned(false)->assertSet('editing', true);
        $this->week()->call('startEditing')->call('saveCells', ['3|09:00|09:45' => ['subject_id' => '2', 'teacher_id' => '2']])->assertReturned(true)->assertSet('editing', true);
        $this->assertSame(['1 2 1 09:00-09:45', '2 2 3 09:00-09:45'], $this->periods(1));

        // The week says so: "with B" after Sonu; a clash (from before) in red under the teacher.
        $this->period(4, 1, 1, 1, '09:00', '09:45', 2);   // Ravi also in Class 6 A on Monday period 1
        $text = $this->text($this->week()->html());
        $this->assertStringContainsString('Period 1 09:00 – 09:45 R Maths Ravi Also in Class 6 · A — S Maths Sonu · with B —', $text);
    }

    // ───────────────────────── Weekly or Simple (2026-12-17) ─────────────────────────

    /** The sections saved as Simple. */
    private function simpleSections(): array
    {
        return DB::table('timetable_layouts')->where('organization_id', $this->org)->where('layout', 'simple')
            ->orderBy('section_id')->pluck('section_id')->map(fn ($id) => (int) $id)->all();
    }

    /** "teacher subject start-end" on each of Monday to Saturday. */
    private function everyDay(int $teacher, int $subject, string $start, string $end): array
    {
        return array_map(fn ($d) => "{$teacher} {$subject} {$d} {$start}-{$end}", [1, 2, 3, 4, 5, 6]);
    }

    public function test_create_box_offers_weekly_or_simple_and_simple_is_the_periods_alone(): void
    {
        $this->day();

        // The box: the class, the section and the type — Weekly unless Simple is picked.
        $page = Livewire::test(TimeTable::class)->call('startCreate')->assertSet('pickLayout', 'weekly');
        $box  = substr($page->html(), strpos($page->html(), 'data-tt-pick'));
        $this->assertStringContainsString('data-tt-type', $box);
        $this->assertMatchesRegularExpression('/<input type="radio" name="tt-pick-layout" value="weekly" wire:model.live="pickLayout"\s+checked>.*?Weekly.*?<input type="radio" name="tt-pick-layout" value="simple" wire:model.live="pickLayout"\s*>.*?Simple/s', $box);

        $page->set('pickClass', '1')->set('pickSection', '2')->set('pickLayout', 'simple')->call('openPicked')
            ->assertSet('editing', true)->assertSet('editLayout', 'simple')->assertSet('filterSection', '2');

        // A card a period to fill — no days.
        $html = $page->html();
        $card = $this->text(substr($html, strpos($html, 'Class 5 · B</h3>')));
        $this->assertStringContainsString('New simple timetable', $card);
        $this->assertStringContainsString('Period 1 09:00 – 09:45 Add subject Period 2', $card);
        $this->assertStringNotContainsString('Monday', $card);
        $this->assertStringContainsString('aria-label="Simple timetable"', $html);
        $this->assertSame(['0|09:00|09:45', '0|09:45|10:30', '0|11:00|11:45'], array_keys($this->editor($html)['cells']));
        $this->assertStringNotContainsString('wire:click="toggleFilterDay(1)"', $html);   // no days to pick

        // Saved: each period on every day, Monday to Saturday; the section is Simple.
        $page->call('saveCells', ['0|09:00|09:45' => ['subject_id' => '1', 'teacher_id' => '1'], '0|09:45|10:30' => ['subject_id' => '2', 'teacher_id' => '2']])
            ->assertReturned(true)->assertSet('editing', true);
        $want = array_merge($this->everyDay(1, 1, '09:00', '09:45'), $this->everyDay(2, 2, '09:45', '10:30'));
        sort($want);
        $this->assertSame($want, $this->periods(2));
        $this->assertSame([2], $this->simpleSections());

        // Shown as Simple from then on — the days picked in the filters do not split it.
        $html = Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '2')->set('filterDays', [3])->html();
        $text = $this->text(substr($html, strpos($html, 'Class 5 · B</h3>')));
        $this->assertStringContainsString('2 periods · Simple — the same every day, Monday to Saturday', $text);
        $this->assertStringContainsString('Period 1 09:00 – 09:45 Hindi R Ravi Period 2 09:45 – 10:30 Maths S Sonu Lunch break, 10:30 – 11:00 Period 3 11:00 – 11:45 Free', $text);
        // A card a period, each with its subject's icon in its own colour.
        $this->assertSame(3, substr_count($html, 'class="tt-card"'));
        $this->assertStringContainsString('--c: ' . \App\Support\SubjectIcons::color('Hindi'), $html);
        // The teacher's week has the class every day.
        $teacher = $this->text(Livewire::test(TimeTable::class)->call('setViewMode', 'teacher')->set('filterTeacher', '1')->html());
        $this->assertStringContainsString('Ravi 6 periods a week', $teacher);
    }

    public function test_a_simple_timetable_is_changed_on_every_day_at_once(): void
    {
        $this->day();
        foreach ([1, 2, 3, 4, 5, 6] as $d) $this->period(1, 1, 1, $d);   // A: Hindi with Ravi, period 1, every day
        DB::table('timetable_layouts')->insert(['organization_id' => $this->org, 'standard_id' => 1, 'section_id' => 1, 'layout' => 'simple']);

        // Edit (the pencil) opens it as it is: Simple.
        $page = $this->week()->call('startEditing')->assertSet('editLayout', 'simple');
        $this->assertSame(1, $this->editor($page->html())['cells']['0|09:00|09:45']['t']);

        // Sonu takes period 1: on all six days.
        $page->call('saveCells', ['0|09:00|09:45' => ['teacher_id' => '2']])->assertReturned(true)->assertSet('editing', true);
        $this->assertSame($this->everyDay(2, 1, '09:00', '09:45'), $this->periods(1));

        // Only a subject picked: not saved.
        $this->week()->call('startEditing')->call('saveCells', ['0|09:45|10:30' => ['subject_id' => '2']])->assertReturned(false)->assertSet('editing', true);
        $this->assertCount(6, $this->periods(1));

        // Ravi is in Class 6 · A on Tuesday at period 2: busy, cannot be picked, and the save is refused.
        $this->period(4, 1, 1, 2, '09:45', '10:30', 2);
        $html = $this->week()->call('startEditing')->html();
        $this->assertSame([1 => ['clash' => 'Class 6 · A']], $this->editor($html)['where']['0|09:45|10:30']);
        $this->week()->call('startEditing')->call('saveCells', ['0|09:45|10:30' => ['subject_id' => '2', 'teacher_id' => '1']])->assertReturned(false)->assertSet('editing', true);
        $this->assertCount(6, $this->periods(1));

        // No subject and no teacher: a free period, every day.
        $this->week()->call('startEditing')->call('saveCells', ['0|09:00|09:45' => ['subject_id' => '', 'teacher_id' => '']])->assertReturned(true)->assertSet('editing', true);
        $this->assertSame([], $this->periods(1));
        $this->assertSame([1], $this->simpleSections());

        // A key of the week (a day) or a time that is not a period is not taken in a Simple timetable.
        $this->week()->call('startEditing')->call('saveCells', ['1|09:00|09:45' => ['subject_id' => '1', 'teacher_id' => '1'], '0|07:00|07:30' => ['subject_id' => '1', 'teacher_id' => '1']]);
        $this->assertSame([], $this->periods(1));
    }

    public function test_a_weekly_timetable_made_simple_is_the_same_every_day_and_back(): void
    {
        $this->day();
        foreach ([1, 2, 3, 4, 5] as $d) $this->period(1, 1, 1, $d);   // A: Hindi with Ravi, Monday to Friday
        $this->period(1, 2, 2, 6);                                    // and Maths with Sonu on Saturday

        // Its own layout is picked with the section; Simple says what it will do.
        $page = Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '1')->call('startCreate')
            ->assertSet('pickSection', '1')->assertSet('pickLayout', 'weekly');
        $this->assertStringNotContainsString('becomes the same on every day', $page->html());
        $page->set('pickLayout', 'simple');
        $this->assertStringContainsString('This section has a weekly timetable. Saved as Simple, each period becomes the same on every day.', $page->html());

        // Opened as Simple: what it has on most days, and a word that Save evens it out.
        $page->call('openPicked')->assertSet('editLayout', 'simple');
        $html = $page->html();
        $this->assertSame(1, $this->editor($html)['cells']['0|09:00|09:45']['s']);
        $this->assertStringContainsString('Save makes each period the same on all six days', $this->text($html));
        // Save works with nothing picked: the switch to Simple is to be saved.
        $this->assertStringContainsString('data-pending="1"', $html);

        // Nothing picked, Save: Hindi with Ravi every day; the section is Simple.
        $page->call('saveCells', [])->assertReturned(true)->assertSet('editing', true);
        $this->assertSame($this->everyDay(1, 1, '09:00', '09:45'), $this->periods(1));
        $this->assertSame([1], $this->simpleSections());
        // Still on the grid, and Save dull until the next change.
        $this->assertStringContainsString('data-pending="0"', $page->html());
        $this->assertStringContainsString('data-tt-editor', $page->html());

        // Back to Weekly: picked with the section now, and nothing in it changes.
        $back = Livewire::test(TimeTable::class)->set('filterClass', '1')->set('filterSection', '1')->call('startCreate')->assertSet('pickLayout', 'simple');
        $back->set('pickLayout', 'weekly')->call('openPicked')->assertSet('editLayout', 'weekly');
        $this->assertCount(18, $this->editor($back->html())['cells']);
        $back->call('saveCells', [])->assertReturned(true)->assertSet('editing', true);
        $this->assertSame([], $this->simpleSections());
        $this->assertSame($this->everyDay(1, 1, '09:00', '09:45'), $this->periods(1));
        $this->assertStringContainsString('Period Monday Tuesday', $this->text($this->week()->html()));

        // A section without a timetable keeps the type picked in the box.
        Livewire::test(TimeTable::class)->call('startCreate')->set('pickLayout', 'simple')
            ->set('pickClass', '1')->set('pickSection', '3')->assertSet('pickLayout', 'simple');
    }

    public function test_deleting_a_simple_timetable_makes_the_section_weekly_again(): void
    {
        $this->day();
        foreach ([1, 2, 3, 4, 5, 6] as $d) $this->period(1, 1, 1, $d);
        DB::table('timetable_layouts')->insert(['organization_id' => $this->org, 'standard_id' => 1, 'section_id' => 1, 'layout' => 'simple']);

        $this->week()->call('onDeleteSection', 1, 1)->call('confirmDelete');
        $this->assertSame([], $this->periods(1));
        $this->assertSame([], $this->simpleSections());
    }

    public function test_a_simple_period_shows_what_it_has_on_most_days(): void
    {
        $this->assertNull(\App\Models\Admin\TimetableLayout::sameEveryDay([]));
        $this->assertNull(\App\Models\Admin\TimetableLayout::sameEveryDay([7 => [['subject' => 1, 'teacher' => 1]]]));

        $one = \App\Models\Admin\TimetableLayout::sameEveryDay([
            3 => [['subject' => 2, 'teacher' => 2, 'x' => 'b']],
            1 => [['subject' => 1, 'teacher' => 1, 'x' => 'a']],
            2 => [['subject' => 2, 'teacher' => 2, 'x' => 'b']],
            4 => [['subject' => 1, 'teacher' => 1, 'x' => 'a']],
        ]);
        // A tie (two days each): the one on the earlier day.
        $this->assertSame(['subject' => 1, 'teacher' => 1, 'x' => 'a', 'days' => [1, 4]], $one);
    }
}
