<?php

namespace Tests\Feature;

use App\Livewire\Admin\More;
use Tests\TestCase;

/**
 * The admin's More screen (user's ask of 2026-11-25): no Profile tile (it is
 * the sidebar's user card), and the tiles in the user's order; those the school
 * has share the rows evenly, so a module turned off leaves no gap (2026-12-25).
 */
class AdminMoreTilesTest extends TestCase
{
    public function test_tiles_are_in_the_users_order_and_fill_every_row_without_profile(): void
    {
        $more = new More();
        $more->mount();

        $this->assertSame([
            'Messaging', 'Push Notification', 'Reception', 'Gatepass', 'Users', 'Boards',
            'Admissions', 'Website Data', 'Exam Copy', 'Complaints', 'Contact Admin', 'Setting',
            'Rules & Regulation', 'About App', 'Rate LMS', 'Terms & Conditions', 'Privacy Policy', 'Terms Of Use',
            'ITI',   // only for a school ITI is on for (AdminItiTest)
        ], array_column($more->items, 'title'));
        $this->assertNotContains('admin.profile', array_column($more->items, 'route'));

        // Nineteen tiles: 5, 5, 5, 4 — each carries how many share its row.
        $html = view('livewire.admin.more', ['items' => $more->items, 'organization' => 9])->render();
        $this->assertStringNotContainsString('--row', $html);
        $this->assertSame(15, substr_count($html, '--cols: 5;'));
        $this->assertSame(4, substr_count($html, '--cols: 4;'));
        $this->assertStringNotContainsString('>Profile<', $html);
    }

    public function test_rows_are_even_and_never_over_six(): void
    {
        $this->assertSame([[], [1], [6], [4, 3], [6, 6, 5], [6, 6, 6]], array_map(More::perRow(...), [0, 1, 6, 7, 17, 18]));
    }
}
