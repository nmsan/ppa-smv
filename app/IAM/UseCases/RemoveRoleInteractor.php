<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Concerns\ManagesOffices;
use App\IAM\UseCases\Exceptions\IAMException;

/** A super admin takes an office away. Their other roles stay. */
final readonly class RemoveRoleInteractor
{
    use ManagesOffices;

    /** @return array{0: User, 1: string} the person and the role's label */
    public function execute(User $user, string $role, string $personId): array
    {
        $this->authorise($user);
        $office = $this->changeableOffice($role);

        $person = User::query()->find($personId) ?? throw IAMException::accountNotFound();
        $person->removeRole($office);

        activity('security')
            ->causedBy($user)
            ->performedOn($person)
            ->event('role-revoked')
            ->withProperties(['role' => $office->name])
            ->log('Role removed on the Roles page');

        return [$person, self::label($office->name)];
    }
}
