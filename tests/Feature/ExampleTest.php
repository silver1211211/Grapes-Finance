<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_redirects_to_the_admin_panel(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/admin');
    }

    public function test_unknown_browser_pages_redirect_to_the_public_site(): void
    {
        $response = $this->get('/this-page-does-not-exist');

        $response->assertRedirect('https://adsgalaxy.online');
    }
}
