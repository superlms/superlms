<?php

namespace Tests\Feature;

use App\Livewire\SuperAdmin\Listing;
use App\Models\SchoolListing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Super Admin → Listing → Export: the listed schools as a PDF on the Ledger
 * statement's paper, following the page's filters, with an empty Remark column.
 */
class SuperAdminListingExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('l', 32))]);
        Carbon::setTestNow('2026-12-27 12:00:00');

        (require base_path('database/migrations/2026_07_17_000004_create_school_listings_table.php'))->up();
        (require base_path('database/migrations/2026_07_17_000005_add_payment_fields_to_school_listings.php'))->up();

        $user = new User(['name' => 'Super', 'email' => 'super@example.com']);
        $user->id = 1;
        $user->role = 'super-admin';
        $this->actingAs($user);

        // More than one page of the list (10 a page).
        foreach (range(1, 11) as $i) {
            SchoolListing::create(['name' => "Pending School $i", 'location' => 'Aligarh', 'status' => 'pending']);
        }
        SchoolListing::create([
            'name' => 'Sunrise Public School', 'email' => 'info@sunrise.test', 'mobile' => '9876543210', 'location' => 'Khair',
            'address' => 'Near the bus stand, Khair Road', 'classes' => 'Nursery to 12', 'no_of_students' => 1250, 'avg_fee' => 1500,
            'status' => 'approved', 'payment_type' => 'monthly', 'payment_amount' => 5000,
        ]);
        SchoolListing::create(['name' => 'Moon School', 'location' => 'Khair', 'status' => 'rejected', 'remark' => 'Call again in April']);
    }

    private function paper($schools, array $filters = []): string
    {
        return view('pdf.super-admin.school-listing', [
            'platform' => ['name' => 'SuperLMS', 'company' => '', 'address' => '', 'email' => '', 'mobile' => '', 'website' => ''],
            'logoSrc' => null, 'schools' => $schools, 'filters' => $filters, 'generatedAt' => now(),
        ])->render();
    }

    public function test_the_header_has_an_export_icon_that_downloads_a_pdf(): void
    {
        $page = Livewire::test(Listing::class)->assertSeeHtml('wire:click="exportListing"')->assertSeeHtml('title="Export"');

        $page->call('exportListing')->assertFileDownloaded('superlms_school_listing_20261227.pdf');
        $this->assertStringStartsWith('%PDF', base64_decode($page->effects['download']['content']));
    }

    public function test_the_export_has_every_page_of_what_the_filters_show(): void
    {
        $export = function (array $set) {
            $page = new class extends Listing {
                public function rows() { return $this->filteredSchools()->get(); }
            };
            foreach ($set as $key => $value) {
                $page->$key = $value;
            }

            return $page->rows()->pluck('name');
        };

        $this->assertCount(13, $export([]));
        $this->assertCount(11, $export(['statusFilter' => 'pending']));
        $this->assertEqualsCanonicalizing(['Sunrise Public School', 'Moon School'], $export(['locationFilter' => 'Khair'])->all());
        $this->assertSame(['Sunrise Public School'], $export(['search' => '98765'])->all());
    }

    public function test_the_remark_column_is_empty_on_every_row(): void
    {
        $html = $this->paper(SchoolListing::all(), ['Location' => 'Khair']);

        $this->assertStringContainsString('>Remark</th>', $html);
        $this->assertSame(13, substr_count($html, '<div class="remark"></div>'));
        // The saved remark stays with the status, as on the page.
        $this->assertStringContainsString('Call again in April', $html);
        $this->assertStringContainsString('Monthly / 5,000', $html);
        $this->assertStringContainsString('1,250', $html);
        $this->assertStringContainsString('No schools to show.', $this->paper(collect()));
    }
}
