<?php

use App\Domain\Access\Role;
use App\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** A migrated SQLite file standing in for the database the site was built with. */
function sourceDatabase(): string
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

it('copies the data, leaves out .test logins and unlinks what they owned', function () {
    $path = sourceDatabase();

    $this->artisan('db:import-sqlite', ['path' => $path, '--force' => true])->assertSuccessful();

    expect(User::query()->pluck('email')->all())->toBe(['real@example.com'])
        ->and(MemberModel::query()->count())->toBe(2)
        ->and(MemberModel::query()->find('01JTESTMEMBER0000000000001')->user_id)->toBe(2)
        ->and(MemberModel::query()->find('01JTESTMEMBER0000000000001')->approved_by)->toBeNull()
        ->and(MemberModel::query()->find('01JTESTMEMBER0000000000002')->user_id)->toBeNull()
        ->and(DB::table('model_has_roles')->count())->toBe(0)
        ->and(DB::table('sessions')->count())->toBe(0);
});

it('keeps .test logins when asked and refuses to overwrite without confirmation', function () {
    $path = sourceDatabase();
    User::factory()->create();

    $this->artisan('db:import-sqlite', ['path' => $path])
        ->expectsConfirmation('The target already has accounts or members. Replace ALL its data with the SQLite data?', 'no')
        ->assertFailed();
    expect(MemberModel::query()->count())->toBe(0);

    $this->artisan('db:import-sqlite', ['path' => $path, '--force' => true, '--keep-test-accounts' => true])->assertSuccessful();
    expect(User::query()->count())->toBe(2)->and(DB::table('model_has_roles')->count())->toBe(1);
});

it('gives and removes a role from the command line', function () {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create(['email' => 'chair@example.com']);

    $this->artisan('user:grant-role', ['email' => 'Chair@Example.com', 'role' => 'super-admin'])->assertSuccessful();
    expect($user->fresh()->hasRole(Role::SuperAdmin->value))->toBeTrue();

    $this->artisan('user:grant-role', ['email' => 'chair@example.com', 'role' => 'super-admin', '--revoke' => true])->assertSuccessful();
    expect($user->fresh()->hasRole(Role::SuperAdmin->value))->toBeFalse();

    $this->artisan('user:grant-role', ['email' => 'chair@example.com', 'role' => 'king'])->assertFailed();
    $this->artisan('user:grant-role', ['email' => 'nobody@example.com', 'role' => 'member'])->assertFailed();
});

it('turns the class names of older files into the aliases the app now stores', function () {
    $this->seed(RoleSeeder::class);
    $path = sourceDatabase();
    DB::connection('test_source')->table('model_has_roles')->update(['model_type' => 'App\\Models\\User']);

    $this->artisan('db:import-sqlite', ['path' => $path, '--force' => true, '--keep-test-accounts' => true])->assertSuccessful();

    expect(DB::table('model_has_roles')->value('model_type'))->toBe('user')
        ->and(User::query()->find(1)->hasRole('super-admin'))->toBeTrue();
});
