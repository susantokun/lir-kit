<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Kept so that Pest's setup does not add its own example, which expects "/" to answer 200.
 */
class ExampleTest extends TestCase
{
    public function test_the_home_page_leads_to_the_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }
}
