<?php

declare(strict_types=1);

namespace App\Foundation\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

final class ImportSqliteDatabaseTest extends TestCase
{
    private function sourceDatabase(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ppa-src-').'.sqlite';
        touch($path);
        register_shutdown_function(fn () => @unlink($path));
        config(['database.connections.test_source' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Artisan::call('migrate', ['--database' => 'test_source', '--force' => true]);

        $src = DB::connection('test_source');
        $src->table('users')->insert([
            ['id' => 1, 'name' => 'Dev Admin', 'email' => 'admin@ppa.test', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'Real Person', 'email' => 'real@example.com', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $roleId = $src->table('roles')->insertGetId(['name' => 'super-admin', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $src->table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => (new User)->getMorphClass(), 'model_id' => 1]);
        $src->table('members')->insert([
            ['id' => '01JTESTMEMBER0000000000001', 'user_id' => 2, 'approved_by' => 1, 'membership_number' => 'M-001', 'full_name' => 'Real Person',
                'category' => 'annual', 'status' => 'approved', 'source' => 'register', 'applied_at' => now()],
            ['id' => '01JTESTMEMBER0000000000002', 'user_id' => 1, 'approved_by' => null, 'membership_number' => 'M-002', 'full_name' => 'Linked To Dev',
                'category' => 'annual', 'status' => 'approved', 'source' => 'register', 'applied_at' => now()],
        ]);
        $src->table('sessions')->insert(['id' => 's1', 'user_id' => 2, 'payload' => 'x', 'last_activity' => time()]);

        return $path;
    }

    #[Test]
    public function when_a_live_database_is_imported_then_test_logins_are_left_out_and_unlinked(): void
    {
        $path = $this->sourceDatabase();

        $this->artisan('db:import-sqlite', ['path' => $path, '--force' => true])->assertSuccessful();

        $this->assertSame(['real@example.com'], User::query()->pluck('email')->all());
        $this->assertSame(2, Member::query()->count());
        $this->assertSame(2, Member::query()->find('01JTESTMEMBER0000000000001')->user_id);
        $this->assertNull(Member::query()->find('01JTESTMEMBER0000000000001')->approved_by);
        $this->assertNull(Member::query()->find('01JTESTMEMBER0000000000002')->user_id);
        $this->assertSame(0, DB::table('model_has_roles')->count());
        $this->assertSame(0, DB::table('sessions')->count());
    }

    #[Test]
    public function when_asked_then_test_logins_are_kept_and_nothing_is_overwritten_unconfirmed(): void
    {
        $path = $this->sourceDatabase();
        User::factory()->create();

        $this->artisan('db:import-sqlite', ['path' => $path])
            ->expectsConfirmation('The target already has accounts or members. Replace ALL its data with the SQLite data?', 'no')
            ->assertFailed();
        $this->assertSame(0, Member::query()->count());

        $this->artisan('db:import-sqlite', ['path' => $path, '--force' => true, '--keep-test-accounts' => true])->assertSuccessful();
        $this->assertSame(2, User::query()->count());
        $this->assertSame(1, DB::table('model_has_roles')->count());
    }

    #[Test]
    public function when_an_older_file_has_class_names_then_they_become_aliases(): void
    {
        $path = $this->sourceDatabase();
        DB::connection('test_source')->table('model_has_roles')->update(['model_type' => 'App\\Models\\User']);

        $this->artisan('db:import-sqlite', ['path' => $path, '--force' => true, '--keep-test-accounts' => true])->assertSuccessful();

        $this->assertSame('user', DB::table('model_has_roles')->value('model_type'));
        $this->assertTrue(User::query()->find(1)->hasRole('super-admin'));
    }
}
