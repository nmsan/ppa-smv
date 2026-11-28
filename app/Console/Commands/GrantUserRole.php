<?php

namespace App\Console\Commands;

use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Gives an account a role from the server's command line, for example the
 * first super admin on a new site, who can then manage everyone else.
 *
 *   php artisan user:grant-role someone@example.com super-admin
 *   php artisan user:grant-role someone@example.com super-admin --revoke
 */
class GrantUserRole extends Command
{
    protected $signature = 'user:grant-role
        {email : Email address of the account}
        {role : One of: super-admin, membership-secretary, batch-representative, treasurer, content-editor, committee-member, member}
        {--revoke : Remove the role instead}';

    protected $description = 'Give an account a role (or remove it with --revoke)';

    public function handle(): int
    {
        $role = Role::tryFrom((string) $this->argument('role'));
        if (! $role) {
            $this->error('Unknown role. Use one of: '.implode(', ', array_map(fn (Role $r) => $r->value, Role::cases())).'.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error("No account with the email {$this->argument('email')}. The person must sign up on the website first.");

            return self::FAILURE;
        }

        if (! $this->option('revoke')) {
            RoleModel::findOrCreate($role->value, 'web'); // a brand-new database has no roles until RoleSeeder runs
        }
        $this->option('revoke') ? $user->removeRole($role->value) : $user->assignRole($role->value);

        activity('security')
            ->performedOn($user)
            ->event($this->option('revoke') ? 'role-revoked' : 'role-granted')
            ->withProperties(['role' => $role->value])
            ->log(($this->option('revoke') ? 'Role removed' : 'Role given').' from the command line');

        $this->info(($this->option('revoke') ? "Removed {$role->value} from" : "Gave {$role->value} to")." {$user->name} <{$user->email}>.");
        $this->line('Roles now: '.($user->getRoleNames()->implode(', ') ?: 'none'));

        return self::SUCCESS;
    }
}
