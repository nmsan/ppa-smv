<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Concerns;

use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\IAM\UseCases\Exceptions\IAMException;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * The Roles page: a super admin gives people the roles that already exist.
 * Roles are only made by migrations and seeders, never from the page.
 */
trait ManagesOffices
{
    private function authorise(User $user): void
    {
        if (! $user->holds(Role::SuperAdmin)) {
            throw IAMException::onlySuperAdmin();
        }
    }

    /** A role shown on the page; super admin and member are treated as not there. */
    private function office(string $name): RoleModel
    {
        if (in_array($name, Role::hiddenFromRolesPage(), true)) {
            throw IAMException::roleNotFound();
        }

        return RoleModel::query()->where('name', $name)->where('guard_name', 'web')->first()
            ?? throw IAMException::roleNotFound();
    }

    /** An office whose holders can be changed here (not one that follows appointments elsewhere). */
    private function changeableOffice(string $name): RoleModel
    {
        $role = $this->office($name);

        if (($reason = Role::appointedElsewhere($name)) !== null) {
            throw IAMException::roleAppointedElsewhere($reason);
        }

        return $role;
    }

    private static function label(string $name): string
    {
        return ucfirst(str_replace('-', ' ', $name));
    }
}
