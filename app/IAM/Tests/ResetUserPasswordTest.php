<?php

declare(strict_types=1);

namespace App\IAM\Tests;

use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;

final class ResetUserPasswordTest extends TestCase
{
    #[Test]
    public function when_the_password_is_typed_twice_then_it_is_set(): void
    {
        $user = User::factory()->create(['email' => 'secretary@example.test']);

        $this->artisan('user:reset-password', ['email' => 'Secretary@Example.test '])
            ->expectsQuestion('New password (at least 8 characters)', 'new-secret-123')
            ->expectsQuestion('Type it again', 'new-secret-123')
            ->expectsOutputToContain('Password reset for')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('new-secret-123', $user->fresh()->password));

        $log = DB::table('activity_log')->where('log_name', 'security')->first();
        $this->assertSame('password-reset', $log->event);
        $this->assertSame((string) $user->id, (string) $log->subject_id);
    }

    #[Test]
    public function when_asked_to_generate_then_a_strong_password_is_set_and_shown_once(): void
    {
        $user = User::factory()->create();
        $old = $user->password;

        $this->artisan('user:reset-password', ['email' => $user->email, '--generate' => true])
            ->expectsOutputToContain('New password:')
            ->assertSuccessful();

        $this->assertNotSame($old, $user->fresh()->password);
    }

    #[Test]
    public function when_passwords_differ_or_are_short_then_nothing_changes(): void
    {
        $user = User::factory()->create();
        $old = $user->password;

        $this->artisan('user:reset-password', ['email' => $user->email])
            ->expectsQuestion('New password (at least 8 characters)', 'short')
            ->expectsQuestion('Type it again', 'short')
            ->expectsQuestion('New password (at least 8 characters)', 'long-enough-1')
            ->expectsQuestion('Type it again', 'different-2')
            ->expectsQuestion('New password (at least 8 characters)', 'long-enough-1')
            ->expectsQuestion('Type it again', 'different-3')
            ->expectsOutputToContain('Password not changed.')
            ->assertFailed();

        $this->assertSame($old, $user->fresh()->password);
    }

    #[Test]
    public function when_no_account_has_the_email_then_it_says_so(): void
    {
        $this->artisan('user:reset-password', ['email' => 'nobody@example.test'])
            ->expectsOutputToContain('No account with the email nobody@example.test')
            ->assertFailed();
    }
}
