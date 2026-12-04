<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\ChangeUserRoleRequest;
use Spatie\Permission\Models\Role as RoleModel;

final readonly class ChangeUserRoleInteractor
{
    public function execute(ChangeUserRoleRequest $request): User
    {
        $user = User::query()->where('email', $request->email)->first()
            ?? throw IAMException::noAccount($request->email);

        if ($request->revoke) {
            $user->removeRole($request->role->value);
        } else {
            // A brand-new database has no roles until RoleSeeder runs.
            RoleModel::findOrCreate($request->role->value, 'web');
            $user->assignRole($request->role->value);
        }

        activity('security')
            ->performedOn($user)
            ->event($request->revoke ? 'role-revoked' : 'role-granted')
            ->withProperties(['role' => $request->role->value])
            ->log(($request->revoke ? 'Role removed' : 'Role given').' from the command line');

        return $user;
    }
}
