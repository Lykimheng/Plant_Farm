<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The pages the App Store listing links to open without signing in. */
class PublicPagesTest extends TestCase
{
    public function test_privacy_terms_and_support_pages_are_public(): void
    {
        config(['shop.support_email' => 'help@example.test']);

        $this->get('/privacy')->assertOk()->assertSee('Privacy Policy')->assertSee('help@example.test');
        $this->get('/terms')->assertOk()->assertSee('Terms of Use')->assertSee('objectionable content');
        $this->get('/support')->assertOk()->assertSee('Delete account')->assertSee('mailto:help@example.test', false);
    }
}
