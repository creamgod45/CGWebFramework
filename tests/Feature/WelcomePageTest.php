<?php

namespace Tests\Feature;

use Tests\TestCase;

class WelcomePageTest extends TestCase
{
    public function test_welcome_page_links_to_official_docs(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-landing', false)
            ->assertSee(config('cg-starter.docs_url'), false);
    }
}
