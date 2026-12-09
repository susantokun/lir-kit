<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Dipertahankan agar setup Pest tidak menambahkan contohnya sendiri, yang mengharapkan "/" menjawab 200.
 */
class ExampleTest extends TestCase
{
    public function test_the_home_page_leads_to_the_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }
}
