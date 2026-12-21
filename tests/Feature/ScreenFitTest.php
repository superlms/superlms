<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Phones and tablets (2026-12-21): no page wider than its screen. The widths
 * themselves are measured in a browser; this keeps the rules that hold them
 * from being taken out by accident.
 */
class ScreenFitTest extends TestCase
{
    public function test_the_website_cuts_whatever_sticks_out_at_the_pages_edge(): void
    {
        $css = preg_replace('/\s+/', ' ', file_get_contents(public_path('site/site.css')));

        // `hidden` on the body alone is handed to the window, and a phone then lays the page out wider.
        $this->assertStringContainsString('@supports (overflow: clip) { html { overflow-x: hidden; } body { overflow-x: clip; } }', $css);
        // One column: nothing waits off the right edge to slide in.
        $this->assertStringContainsString('@media (max-width: 980px) { .js .rv-l, .js .rv-r { transform: translateY(26px); } }', $css);
    }

    public function test_the_panels_tables_scroll_in_their_own_box_and_touch_screens_have_no_strip(): void
    {
        $css = preg_replace('/\s+/', ' ', file_get_contents(resource_path('css/app.css')));
        $this->assertStringContainsString('.min-h-screen :not(td, th):has(> table:not(.an-cmp)) { position: relative; overflow-x: auto; }', $css);
        // A table that names its own width keeps it.
        $this->assertStringContainsString('.min-h-screen table:not([class*="min-w-["])', $css);

        $layout = preg_replace('/\s+/', ' ', file_get_contents(resource_path('views/components/layouts/app.blade.php')));
        $this->assertStringContainsString('@media (pointer: coarse) { #main-scroll::-webkit-scrollbar,', $layout);

        // A browser drops a whole rule with one :has() inside another.
        $fit = preg_replace('#/\*.*?\*/#s', '', file_get_contents(resource_path('views/partials/screen-fit.blade.php')));
        $this->assertDoesNotMatchRegularExpression('/:has\((?:[^()]|\([^()]*\))*:has\(/', $css . $fit);
    }
}
