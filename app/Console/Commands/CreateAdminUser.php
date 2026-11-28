<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksForPassword;
use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Creates a super admin account from the server's command line, for example
 * the first admin on a new site. They can then give everyone else their roles
 * from the admin portal or with user:grant-role.
 *
 *   php artisan user:create-admin chair@example.com --name="Kamal Perera"             asks for the password
 *   php artisan user:create-admin chair@example.com --name="Kamal Perera" --generate  creates a random one
 *
 * For an account that already exists, use: php artisan user:grant-role <email> super-admin
 */
class CreateAdminUser extends Command
{
    use AsksForPassword;

    protected $signature = 'user:create-admin
        {email : Email address for the new account}
        {--name= : Full name (asked for if left out)}
        {--generate : Create a random password and show it once}';

    protected $description = 'Create a new super admin account';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        if (User::query()->where('email', $email)->exists()) {
            $this->error("An account with {$email} already exists.");
            $this->line("To make it an admin: php artisan user:grant-role {$email} super-admin");

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?? $this->ask('Full name')));

        $validator = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255']],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $password = $this->option('generate') ? Str::password(16) : $this->askForPassword('No account was created.');
        if ($password === null) {
            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email, $password) {
            $user = User::query()->forceCreate([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ]);
            // A brand-new database has no roles until RoleSeeder runs.
            RoleModel::findOrCreate(Role::SuperAdmin->value, 'web');
            $user->assignRole(Role::SuperAdmin->value);

            activity('security')
                ->performedOn($user)
                ->event('admin-created')
                ->log('Super admin account created from the command line');

            return $user;
        });

        $this->info("Created super admin {$user->name} <{$user->email}>. They can sign in now.");

        if ($this->option('generate')) {
            $this->newLine();
            $this->line("  Password: <options=bold>{$password}</>");
            $this->newLine();
            $this->warn('This is shown only once. Give it to them privately and ask them to change it in Settings → Password.');
        }

        return self::SUCCESS;
    }
}
