<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    public function test_example(): void
    {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('h', 32))]);   // the page's cookies are encrypted

        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
