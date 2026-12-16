<?php

namespace Tests\Feature;

use App\Application\Admin\Controllers\Api\User\UserController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserStatisticsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'admin_user_statistics_test', 'database.connections.admin_user_statistics_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('admin_user_statistics_test');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('dialcode')->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->text('title');
            $table->integer('priority')->default(1);
        });

        Schema::create('user_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('city_id')->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('user_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('phone')->nullable();
            $table->string('dialcode')->nullable();
            $table->string('is_default')->default('false');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('educational_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Route::get('/_test/admin/users', [UserController::class, 'index']);
        Route::get('/_test/admin/users/stats', [UserController::class, 'stats']);
        Route::get('/_test/admin/users/{id}', [UserController::class, 'show']);
    }

    public function test_users_api_returns_database_request_counts_and_real_pagination_totals(): void
    {
        $userIds = [
            $this->createUser('Active user', 'active@example.test', 'active'),
            $this->createUser('Suspended user', 'suspended@example.test', 'suspended'),
            $this->createUser('Banned user', 'banned@example.test', 'banned'),
        ];

        DB::table('educational_requests')->insert([
            ['requester_id' => $userIds[0], 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            ['requester_id' => $userIds[0], 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            ['requester_id' => $userIds[0], 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()],
            ['requester_id' => $userIds[1], 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            ['requester_id' => $userIds[2], 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
        ]);

        $this->getJson('/_test/admin/users?per_page=1&page=3')
            ->assertOk()
            ->assertJsonPath('pagination.meta.page.total', 3)
            ->assertJsonPath('pagination.meta.page.current', 3)
            ->assertJsonPath('data.0.id', $userIds[0])
            ->assertJsonPath('data.0.request_count', 2);
    }

    public function test_user_stats_cover_all_non_deleted_users_and_each_status(): void
    {
        $activeUserId = $this->createUser('Active user', 'active@example.test', 'active');
        $inactiveUserId = $this->createUser('Inactive user', 'inactive@example.test', 'inactive');
        $suspendedUserId = $this->createUser('Suspended user', 'suspended@example.test', 'suspended');
        $bannedUserId = $this->createUser('Banned user', 'banned@example.test', 'banned');
        $unknownUserId = $this->createUser('Unknown status user', 'unknown@example.test', 'confirmed');
        $this->createUser('Registered-only user', 'registered@example.test', 'active');
        $deletedUserId = $this->createUser('Deleted user', 'deleted@example.test', 'active');

        foreach ([$activeUserId, $inactiveUserId, $suspendedUserId, $bannedUserId, $unknownUserId, $deletedUserId] as $requesterId) {
            DB::table('educational_requests')->insert([
                'requester_id' => $requesterId,
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => $requesterId === $deletedUserId ? now() : null,
            ]);
        }
        DB::table('users')->where('id', $deletedUserId)->update(['deleted_at' => now()]);

        $this->getJson('/_test/admin/users/stats')
            ->assertOk()
            ->assertJsonPath('data.stats.total', 5)
            ->assertJsonPath('data.stats.active', 1)
            ->assertJsonPath('data.stats.inactive', 1)
            ->assertJsonPath('data.stats.suspended', 1)
            ->assertJsonPath('data.stats.banned', 1)
            ->assertJsonPath('data.stats.other', 1);
    }

    public function test_user_profile_falls_back_to_default_address_and_phone_records(): void
    {
        app()->setLocale('ar');
        $userId = $this->createUser('Profile user', 'profile@example.test', 'active');
        $cityId = DB::table('cities')->insertGetId([
            'title' => json_encode(['ar' => 'الرياض', 'en' => 'Riyadh']),
            'priority' => 1,
        ]);
        DB::table('user_addresses')->insert([
            [
                'user_id' => $userId,
                'city_id' => null,
                'address' => null,
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $userId,
                'city_id' => $cityId,
                'address' => 'حي الياسمين، شارع 1',
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('user_phones')->insert([
            [
                'user_id' => $userId,
                'phone' => null,
                'dialcode' => '966',
                'is_default' => 'true',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $userId,
                'phone' => '0555123456',
                'dialcode' => '966',
                'is_default' => 'false',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $uuid = DB::table('users')->where('id', $userId)->value('uuid');

        $this->getJson(sprintf('/_test/admin/users/%s', $uuid))
            ->assertOk()
            ->assertJsonPath('data.user.phone', '0555123456')
            ->assertJsonPath('data.user.city', 'الرياض')
            ->assertJsonPath('data.user.address', 'حي الياسمين، شارع 1');
    }

    private function createUser(string $name, string $email, string $status): int
    {
        return (int) DB::table('users')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'email' => $email,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
