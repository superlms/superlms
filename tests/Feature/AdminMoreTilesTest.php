<?php

namespace Tests\Feature;

use App\Livewire\Admin\More;
use Tests\TestCase;

/**
 * The admin's More screen (user's ask of 2026-11-25): no Profile tile (it is
 * the sidebar's user card), and the tiles in the user's order; those the school
 * has close up, so a module turned off leaves no gap (2026-12-25).
 */
class AdminMoreTilesTest extends TestCase
{
    public function test_tiles_are_in_the_users_order_and_close_up_without_profile(): void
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

        $html = view('livewire.admin.more', ['items' => $more->items, 'organization' => 9])->render();
        // All one size (2026-12-25): the grid places them, no row has a width of its own.
        $this->assertStringNotContainsString('--cols', $html);
        $this->assertSame(19, substr_count($html, 'class="sk-tile"'));
        $this->assertStringNotContainsString('>Profile<', $html);
    }

    public function test_each_is_a_tile_in_the_quick_links_look(): void
    {
        $more = new More();
        $more->mount();
        $html = view('livewire.admin.more', ['items' => $more->items, 'organization' => 9])->render();

        $this->assertSame(19, substr_count($html, 'class="sk-tile"'));
        $this->assertSame(19, substr_count($html, 'class="sk-tile-ic"'));
        $this->assertStringNotContainsString('sc-card', $html);
    }

    /** Transport's vehicles are drawn in the platform's teal, whatever the type (2026-12-26). */
    public function test_every_vehicle_is_in_the_platform_colour(): void
    {
        foreach (['Bus', 'Mini Bus', 'Van', 'Auto', 'Car', null] as $type) {
            $svg = view('livewire.admin._partials.vehicle-art', ['type' => $type])->render();
            $this->assertStringContainsString('#0d9488', $svg);
            $this->assertDoesNotMatchRegularExpression('/#(f7b500|3b82f6|23975a|ef5b5b|8b7bd8|e5484d)/', $svg);
        }
    }
}
