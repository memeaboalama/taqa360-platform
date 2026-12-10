<?php

namespace Tests\Feature;

use Tests\TestCase;

class DriverProfileFilesTest extends TestCase
{
    public function test_authenticated_driver_file_route_is_not_redirected_to_home(): void
    {
        $route = app('router')->getRoutes()->getByName('driver:file');

        $this->assertNotNull($route);
        $this->assertNotContains('driver.redirect', $route->gatherMiddleware());
    }

    public function test_profile_displays_uploaded_verification_documents(): void
    {
        $file = (object) [
            'display_url' => 'https://example.test/license.webp',
            'mime_type' => 'image/webp',
            'original_name' => 'license.webp',
        ];

        $html = view('driver::pages.profile.partials.verification-files', [
            'verificationFiles' => collect(['license_copy' => $file]),
        ])->render();

        $this->assertStringContainsString('license.webp', $html);
        $this->assertStringContainsString('https://example.test/license.webp', $html);
        $this->assertStringContainsString('لم يتم رفع المستند بعد', $html);
    }
}
