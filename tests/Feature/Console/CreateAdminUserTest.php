<?php

use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;

it('creates a super admin with the typed password, even before roles are seeded', function () {
    $this->artisan('user:create-admin', ['email' => ' Chair@Example.com ', '--name' => 'Kamal Perera'])
        ->expectsQuestion('New password (at least 8 characters)', 'a-good-password')
        ->expectsQuestion('Type it again', 'a-good-password')
        ->expectsOutputToContain('Created super admin Kamal Perera <chair@example.com>')
        ->assertSuccessful();

    $user = User::query()->where('email', 'chair@example.com')->sole();
    expect($user->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and(Hash::check('a-good-password', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'admin-created')->exists())->toBeTrue();
});

it('asks for the name when it is not given and can generate a password', function () {
    $this->artisan('user:create-admin', ['email' => 'chair@example.com', '--generate' => true])
        ->expectsQuestion('Full name', 'Kamal Perera')
        ->expectsOutputToContain('Password:')
        ->assertSuccessful();

    expect(User::query()->where('email', 'chair@example.com')->value('name'))->toBe('Kamal Perera');
});

it('refuses an existing email, a bad email, and mismatched passwords', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->artisan('user:create-admin', ['email' => 'taken@example.com', '--name' => 'X'])
        ->expectsOutputToContain('user:grant-role taken@example.com super-admin')
        ->assertFailed();

    $this->artisan('user:create-admin', ['email' => 'not-an-email', '--name' => 'X'])->assertFailed();

    $this->artisan('user:create-admin', ['email' => 'new@example.com', '--name' => 'X'])
        ->expectsQuestion('New password (at least 8 characters)', 'one-password')->expectsQuestion('Type it again', 'another-one')
        ->expectsQuestion('New password (at least 8 characters)', 'one-password')->expectsQuestion('Type it again', 'another-one')
        ->expectsQuestion('New password (at least 8 characters)', 'short')->expectsQuestion('Type it again', 'short')
        ->expectsOutputToContain('No account was created.')
        ->assertFailed();

    expect(User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});
