<?php

namespace Tests\Feature;

use App\Services\Lists\ListReportService;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Lists: the list types are cards in the look of Transport's (2026-12-25), each
 * with its own drawing, and a click still opens Create List on that type.
 */
class AdminListsCardsTest extends TestCase
{
    public function test_every_list_type_is_a_card_with_a_drawing_of_its_own(): void
    {
        $definitions = ListReportService::definitions();
        $html = view('livewire.admin.lists', [
            'definitions' => $definitions, 'type' => '', 'showPanel' => false, 'showBackToMore' => false,
            'errors' => new ViewErrorBag(),
        ])->render();

        $this->assertSame(count($definitions), substr_count($html, 'class="sc-card go"'));
        $blank = trim(view('livewire.admin._partials.tile-art', ['art' => 'no such drawing'])->render());
        $this->assertStringNotContainsString($blank, $html);

        foreach ($definitions as $key => $def) {
            $this->assertStringContainsString("wire:click=\"startWith('{$key}')\"", $html);
            $this->assertStringContainsString(e($def['label']) . '</h3>', $html);
            $this->assertStringContainsString(e($def['desc']), $html);
            $this->assertStringContainsString(count($def['columns']) . ' columns to choose from', $html);
        }
    }
}
