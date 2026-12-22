<?php

namespace Tests\Feature;

use Tests\TestCase;

class CategorySearchFilterPersistenceTest extends TestCase
{
    public function test_category_filter_form_preserves_the_active_search_term(): void
    {
        $view = file_get_contents(
            app_path('Application/Ecommerce/resources/views/pages/categories.blade.php')
        );

        $this->assertIsString($view);
        $this->assertStringContainsString(
            '<input type="hidden" name="q" value="{{ request(\'q\') }}">',
            $view
        );
    }
}
