<?php

declare(strict_types=1);

namespace App\IAM\IO\Commands;

use App\IAM\Entities\Models\User;
use App\IAM\IO\Commands\Concerns\AsksForPassword;
use App\IAM\IO\Commands\Concerns\ReportsRefusals;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\SetUserPasswordRequest;
use App\IAM\UseCases\SetUserPasswordInteractor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * For someone who cannot use "Forgot password" (no access to their email).
 *
 *   php artisan user:reset-password member@example.com --generate
 */
class ResetUserPassword extends Command
{
    use AsksForPassword, ReportsRefusals;

    protected $signature = 'user:reset-password
        {email : Email address of the account}
        {--generate : Create a random password and show it once}';

    protected $description = "Reset a user's password";

    public function handle(SetUserPasswordInteractor $setPassword): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        // Checked before asking for a password, so nobody types one in vain.
        if (! User::query()->where('email', $email)->exists()) {
            return $this->noSuchAccount($email);
        }

        $password = $this->option('generate') ? Str::password(16) : $this->askForPassword();
        if ($password === null) {
            return self::FAILURE;
        }

        try {
            $user = $setPassword->execute(SetUserPasswordRequest::validateAndCreate(['email' => $email, 'password' => $password]));
        } catch (IAMException) {
            return $this->noSuchAccount($email);
        } catch (ValidationException $e) {
            return $this->reportInvalid($e);
        }

        $this->info("Password reset for {$user->name} <{$user->email}>.");

        if ($this->option('generate')) {
            $this->showOnce('New password', $password, 'the user');
        }

        return self::SUCCESS;
    }

    private function noSuchAccount(string $email): int
    {
        $this->error("No account with the email {$email}.");
        $this->line('Check the address, or list accounts with: php artisan tinker --execute=\'App\\IAM\\Entities\\Models\\User::pluck("email")\'');

        return self::FAILURE;
    }
}
