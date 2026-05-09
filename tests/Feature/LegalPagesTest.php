<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_terms_page_returns_200(): void
    {
        $response = $this->get('/terms');

        $response->assertStatus(200);
        $response->assertSee('Terms of Service');
        $response->assertSee('Veltrixia');
    }

    public function test_privacy_page_returns_200(): void
    {
        $response = $this->get('/privacy');

        $response->assertStatus(200);
        $response->assertSee('Privacy Policy');
        $response->assertSee('Veltrixia');
    }

    public function test_terms_page_links_to_privacy(): void
    {
        $response = $this->get('/terms');

        $response->assertSee('/privacy');
    }

    public function test_privacy_page_links_to_terms(): void
    {
        $response = $this->get('/privacy');

        $response->assertSee('/terms');
    }

    public function test_terms_named_route_resolves(): void
    {
        $this->assertEquals('/terms', route('terms', [], false));
    }

    public function test_privacy_named_route_resolves(): void
    {
        $this->assertEquals('/privacy', route('privacy', [], false));
    }
}
