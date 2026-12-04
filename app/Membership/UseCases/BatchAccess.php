<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;

/**
 * Who looks after which members. Super admins and the membership secretary
 * see every batch. A batch representative sees and approves only the batch
 * of their own membership record; without one they see none.
 */
final class BatchAccess
{
    /** @var array<int, ?int> */
    private array $batchOf = [];

    public function seesAllBatches(User $user): bool
    {
        return $user->holds(Role::SuperAdmin, Role::MembershipSecretary);
    }

    public function canReviewApplicants(User $user): bool
    {
        return $this->seesAllBatches($user) || $user->holds(Role::BatchRepresentative);
    }

    /** Correcting any member's record (name, NIC, batch, plan) is for the secretary and super admins. */
    public function canEditMembers(User $user): bool
    {
        return $this->seesAllBatches($user);
    }

    public function canApprove(User $user, Member $applicant): bool
    {
        if ($this->seesAllBatches($user)) {
            return true;
        }

        $batch = $applicant->batch()?->key();

        return $batch !== null && $user->holds(Role::BatchRepresentative) && $this->batchOf($user) === $batch;
    }

    /** The batch shown to this person: null means every batch. */
    public function batchShownTo(User $user): ?int
    {
        return $this->seesAllBatches($user) ? null : $this->batchOf($user);
    }

    /** The batch of the person's own membership record, if they have one. */
    public function batchOf(User $user): ?int
    {
        return $this->batchOf[$user->id] ??= Member::query()->where('user_id', $user->id)->value('batch_key');
    }
}
