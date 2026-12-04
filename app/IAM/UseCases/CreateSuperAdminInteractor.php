<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\CreateSuperAdminRequest;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as RoleModel;

/** From the command line, for the first admin on a new server (or a replacement). */
final readonly class CreateSuperAdminInteractor
{
    public function execute(CreateSuperAdminRequest $request): User
    {
        if (User::query()->where('email', $request->email)->exists()) {
            throw IAMException::accountExists($request->email);
        }

        return DB::transaction(function () use ($request): User {
            $user = User::query()->forceCreate([
                'name' => $request->name,
                'email' => $request->email,
                'password' => $request->password,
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
    }
}
