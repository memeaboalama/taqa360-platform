<?php
namespace Tests\Feature;
use Domain\Educator\Models\Educator;
use Tests\TestCase;
use Livewire\Livewire;
use Illuminate\Support\Str;
use Domain\Admin\Models\Admin;

class AdminDocTabTest extends TestCase
{
    public function test_admin_doc_tab_shows_file()
    {
        $admin = new Admin();
        $admin->forceFill(['id' => 1, 'type' => 'admin']);
        $this->actingAs($admin, 'admin');
        $educator = Educator::create([
            'name' => 'Document test educator',
            'email' => 'document-' . Str::uuid() . '@example.test',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => bcrypt('password'),
        ]);

        try {
            $educator->files()->create([
                'file_name' => 'AdminVisibleDoc',
                'original_name' => 'admin.pdf',
                'mime_type' => 'application/pdf',
                'type' => 'general_document',
                'collection_name' => 'passport',
                'storage' => 'public',
                'path' => 'educators/' . $educator->id . '/documents/admin.pdf',
                'size' => 10,
            ]);
            Livewire::test(\Application\Admin\Livewire\Educator\Profile\Tabs\Document::class, ['educator' => $educator])
                ->assertSee('admin.pdf');
        } finally {
            $educator->files()->delete();
            $educator->forceDelete();
        }
    }
}
