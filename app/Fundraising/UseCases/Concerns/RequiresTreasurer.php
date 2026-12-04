<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases\Concerns;

use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;

/** Supporter accounts are the treasurer's (and a super admin's). */
trait RequiresTreasurer
{
    private function authorise(User $user): void
    {
        if (! $user->holds(Role::Treasurer, Role::SuperAdmin)) {
            throw FundraisingException::onlyTreasurer();
        }
    }
}
