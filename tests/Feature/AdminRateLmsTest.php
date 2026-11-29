<?php

namespace Tests\Feature;

use App\Livewire\Admin\RateLms;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * School admin → Rate Our LMS (user's ask of 2026-11-29): the comment sent
 * reads as it was typed — its new lines, not "\n" — with the rating in the
 * middle and the comment in the website's colours and fonts.
 */
class AdminRateLmsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);

        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        // The super admins a rating is announced to: none here.
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('role')->nullable();
            $t->timestamps();
        });
        Schema::create('rate_lms', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->text('feedback')->nullable();
            $t->integer('rating')->default(0);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        DB::table('organizations')->insert(['id' => 9, 'name' => 'Test School']);

        $user = new User(['name' => 'Admin', 'email' => 'admin@example.com']);
        $user->id = 207;
        $user->role = 'admin';
        $user->organization_id = 9;
        $user->setRelation('organization', Organization::find(9));
        $this->actingAs($user);
    }

    public function test_a_comment_sent_from_the_panel_reads_as_it_was_typed(): void
    {
        $typed = "Very positive.\n\nSimple to use — बहुत अच्छा.";

        Livewire::test(RateLms::class)
            ->call('setRating', 5)->set('feedback', $typed)->call('submit')
            ->assertHasNoErrors()->assertSet('rated', true);
        $this->assertSame(json_encode($typed), DB::table('rate_lms')->value('feedback'));   // saved as before

        $page = Livewire::test(RateLms::class)->assertSet('feedback', $typed)->assertSet('rating', 5);
        $html = $page->html();
        $this->assertStringContainsString('>"' . $typed . '"</p>', $html);
        $this->assertStringNotContainsString('\n', strip_tags($html));
        $this->assertStringNotContainsString('\u', strip_tags($html));

        // The rating in the middle, the comment in the website's teal, ink and fonts.
        $this->assertStringContainsString('flex items-center justify-center gap-1', $html);
        foreach (['background-color: #effaf7; border-color: #0d9488', 'color: #0c2620', "'Plus Jakarta Sans'", "'Geist'"] as $look) {
            $this->assertStringContainsString($look, html_entity_decode($html), $look);
        }
        $this->assertStringNotContainsString('border-blue-500', $html);
    }

    public function test_a_comment_sent_from_the_app_as_plain_text_still_shows(): void
    {
        DB::table('rate_lms')->insert(['organization_id' => 9, 'rating' => 4, 'feedback' => 'Good app', 'created_at' => now(), 'updated_at' => now()]);

        Livewire::test(RateLms::class)->assertSet('feedback', 'Good app')->assertSee('4/5 —', false)->assertSee('Very Good');
    }
}
