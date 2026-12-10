<?php

namespace Tests\Feature;

use App\Domain\Admin\Actions\Dashboard\Driver\UpdateDriverFilesAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DriverFilesUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('driver_files', function (Blueprint $table): void {
            $table->id();
            $table->string('file_name');
            $table->string('original_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->string('collection_name')->nullable();
            $table->string('type')->nullable();
            $table->string('storage');
            $table->string('url')->nullable();
            $table->string('path')->nullable();
            $table->integer('order_column')->nullable();
            $table->float('size')->nullable();
            $table->morphs('fileable');
            $table->timestamps();
        });

        Storage::fake('fileDisk');
    }

    public function test_authenticated_driver_file_action_persists_uploaded_document(): void
    {
        $driverId = DB::table('drivers')->insertGetId([
            'name' => 'Test Driver',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $driver = app(UpdateDriverFilesAction::class)->handle($driverId, [
            'files' => [
                'license_copy' => UploadedFile::fake()->image('license.jpg'),
            ],
        ]);

        $storedFile = DB::table('driver_files')
            ->where('fileable_id', $driverId)
            ->where('collection_name', 'license_copy')
            ->first();

        $this->assertNotNull($driver);
        $this->assertNotNull($storedFile);
        Storage::disk('fileDisk')->assertExists($storedFile->path);
    }
}
