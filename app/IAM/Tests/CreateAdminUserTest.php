<?php

declare(strict_types=1);

namespace App\IAM\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;

final class CreateAdminUserTest extends TestCase
{
    #[Test]
    public function when_creating_an_admin_then_it_gets_the_typed_password_even_before_roles_are_seeded(): void
    {
        $this->artisan('user:create-admin', ['email' => ' Chair@Example.com ', '--name' => 'Kamal Perera'])
            ->expectsQuestion('New password (at least 8 characters)', 'a-good-password')
            ->expectsQuestion('Type it again', 'a-good-password')
            ->expectsOutputToContain('Created super admin Kamal Perera <chair@example.com>')
            ->assertSuccessful();

        $user = User::query()->where('email', 'chair@example.com')->sole();
        $this->assertTrue($user->hasRole(Role::SuperAdmin->value));
        $this->assertTrue(Hash::check('a-good-password', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Activity::query()->where('event', 'admin-created')->exists());
    }

    #[Test]
    public function when_no_name_is_given_then_it_is_asked_for_and_a_password_can_be_generated(): void
    {
        $this->artisan('user:create-admin', ['email' => 'chair@example.com', '--generate' => true])
            ->expectsQuestion('Full name', 'Kamal Perera')
            ->expectsOutputToContain('Password:')
            ->assertSuccessful();

        $this->assertSame('Kamal Perera', User::query()->where('email', 'chair@example.com')->value('name'));
    }

    #[Test]
    public function when_the_email_exists_or_is_bad_or_passwords_differ_then_no_admin_is_created(): void
    {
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

        $this->assertFalse(User::query()->where('email', 'new@example.com')->exists());
    }
}
