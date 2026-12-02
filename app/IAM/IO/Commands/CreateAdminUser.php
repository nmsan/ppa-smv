<?php

declare(strict_types=1);

namespace App\IAM\IO\Commands;

use App\IAM\Entities\Models\User;
use App\IAM\IO\Commands\Concerns\AsksForPassword;
use App\IAM\IO\Commands\Concerns\ReportsRefusals;
use App\IAM\UseCases\CreateSuperAdminInteractor;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\CreateSuperAdminRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The first admin on a new server, or a replacement when nobody can sign in.
 *
 *   php artisan user:create-admin chair@example.com --name="Chair Person"
 */
class CreateAdminUser extends Command
{
    use AsksForPassword, ReportsRefusals;

    protected $signature = 'user:create-admin
        {email : Email address for the new account}
        {--name= : Full name (asked for if left out)}
        {--generate : Create a random password and show it once}';

    protected $description = 'Create a new super admin account';

    public function handle(CreateSuperAdminInteractor $createSuperAdmin): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        if (User::query()->where('email', $email)->exists()) {
            return $this->accountExists($email);
        }

        try {
            $name = (string) ($this->option('name') ?? $this->ask('Full name'));
            // Checked before asking for a password, so nobody types one in vain.
            CreateSuperAdminRequest::validate(['name' => $name, 'email' => $email, 'password' => 'placeholder']);

            $password = $this->option('generate') ? Str::password(16) : $this->askForPassword('No account was created.');
            if ($password === null) {
                return self::FAILURE;
            }

            $user = $createSuperAdmin->execute(CreateSuperAdminRequest::validateAndCreate(['name' => $name, 'email' => $email, 'password' => $password]));
        } catch (IAMException) {
            return $this->accountExists($email);
        } catch (ValidationException $e) {
            return $this->reportInvalid($e);
        }

        $this->info("Created super admin {$user->name} <{$user->email}>. They can sign in now.");

        if ($this->option('generate')) {
            $this->showOnce('Password', $password, 'them');
        }

        return self::SUCCESS;
    }

    private function accountExists(string $email): int
    {
        $this->error("An account with {$email} already exists.");
        $this->line("To make it an admin: php artisan user:grant-role {$email} super-admin");

        return self::FAILURE;
    }
}
