<?php

declare(strict_types=1);

namespace App\IAM\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\UseCases\Concerns\ManagesOffices;
use App\IAM\UseCases\Exceptions\IAMException;
use App\IAM\UseCases\Requests\AssignRoleRequest;

/** A super admin gives a person an office. Their other roles stay. */
final readonly class AssignRoleInteractor
{
    use ManagesOffices;

    /** @return array{0: User, 1: string} the person and the role's label */
    public function execute(User $user, string $role, AssignRoleRequest $request): array
    {
        $this->authorise($user);
        $office = $this->changeableOffice($role);

        $person = User::query()->find($request->userId) ?? throw IAMException::accountNotFound();
        $person->assignRole($office);

        activity('security')
            ->causedBy($user)
            ->performedOn($person)
            ->event('role-granted')
            ->withProperties(['role' => $office->name])
            ->log('Role given on the Roles page');

        return [$person, self::label($office->name)];
    }
}
