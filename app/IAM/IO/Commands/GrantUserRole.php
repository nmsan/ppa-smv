<?php

declare(strict_types=1);

namespace App\IAM\IO\Commands;

use App\IAM\IO\Commands\Concerns\ReportsRefusals;
use App\IAM\UseCases\ChangeUserRoleInteractor;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\ChangeUserRoleRequest;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 *   php artisan user:grant-role secretary@example.com membership-secretary
 *   php artisan user:grant-role secretary@example.com membership-secretary --revoke
 */
class GrantUserRole extends Command
{
    use ReportsRefusals;

    protected $signature = 'user:grant-role
        {email : Email address of the account}
        {role : One of: super-admin, membership-secretary, batch-representative, treasurer, content-editor, committee-member, member}
        {--revoke : Remove the role instead}';

    protected $description = 'Give an account a role (or remove it with --revoke)';

    public function handle(ChangeUserRoleInteractor $changeRole): int
    {
        try {
            $request = ChangeUserRoleRequest::validateAndCreate([
                'email' => $this->argument('email'),
                'role' => $this->argument('role'),
                'revoke' => (bool) $this->option('revoke'),
            ]);
            $user = $changeRole->execute($request);
        } catch (IAMException $e) {
            $this->error($e->getMessage().' The person must sign up on the website first.');

            return self::FAILURE;
        } catch (ValidationException $e) {
            return $this->reportInvalid($e);
        }

        $role = $request->role->value;
        $this->info(($request->revoke ? "Removed {$role} from" : "Gave {$role} to")." {$user->name} <{$user->email}>.");
        $this->line('Roles now: '.($user->getRoleNames()->implode(', ') ?: 'none'));

        return self::SUCCESS;
    }
}
