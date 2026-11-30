<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_home_page_renders_package_components(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('CG Component Framework')
            ->assertSee('data-component="greeting"', false)
            ->assertSee('cg-badge', false);
    }

    public function test_custom_component_is_registered(): void
    {
        $this->assertTrue(app('cg.component-catalog')->has('greeting'));
    }
}
