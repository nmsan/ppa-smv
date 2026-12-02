<?php

declare(strict_types=1);

namespace App\IAM\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;

final class GrantUserRoleTest extends TestCase
{
    #[Test]
    public function when_a_role_is_given_or_revoked_then_the_account_has_it_or_not_and_it_is_logged(): void
    {
        $user = User::factory()->create(['email' => 'chair@example.com']);

        $this->artisan('user:grant-role', ['email' => 'Chair@Example.com', 'role' => 'super-admin'])->assertSuccessful();
        $this->assertTrue($user->fresh()->holds(Role::SuperAdmin));

        $this->artisan('user:grant-role', ['email' => 'chair@example.com', 'role' => 'super-admin', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->holds(Role::SuperAdmin));

        $this->assertSame(['role-granted', 'role-revoked'], Activity::query()->where('log_name', 'security')->orderBy('id')->pluck('event')->all());
    }

    #[Test]
    public function when_the_role_is_unknown_then_it_lists_the_roles(): void
    {
        User::factory()->create(['email' => 'chair@example.com']);

        $this->artisan('user:grant-role', ['email' => 'chair@example.com', 'role' => 'king'])
            ->expectsOutputToContain('Unknown role. Use one of: super-admin')
            ->assertFailed();
    }

    #[Test]
    public function when_nobody_has_the_email_then_they_are_told_to_sign_up_first(): void
    {
        $this->artisan('user:grant-role', ['email' => 'nobody@example.com', 'role' => 'member'])
            ->expectsOutputToContain('must sign up on the website first')
            ->assertFailed();
    }
}
