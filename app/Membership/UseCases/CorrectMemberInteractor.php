<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Batch;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPlan;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\CorrectMemberRequest;

/** The membership secretary (or a super admin) corrects a member's record from the member list. */
final readonly class CorrectMemberInteractor
{
    public function __construct(private BatchAccess $access) {}

    public function execute(User $user, string $memberId, CorrectMemberRequest $request): Member
    {
        if (! $this->access->canEditMembers($user)) {
            throw MembershipException::onlySecretaryEdits();
        }

        $member = Member::query()->find($memberId) ?? throw MembershipException::memberNotFound();

        $nic = $request->clearNic ? null : (Member::normaliseNic($request->nic) ?? $member->nic);
        if ($nic !== null && $nic !== $member->nic && Member::query()->withNic($nic)->whereKeyNot($member->id)->exists()) {
            throw MembershipException::nicBelongsToAnotherMember();
        }

        $member->correctBySecretary(
            $request->details($nic),
            $request->olYear || $request->alYear ? Batch::of($request->olYear, $request->alYear) : null,
            $request->category,
            // A new plan brings its current fee; honorary has no plan and no fee.
            MembershipPlan::for($request->category)?->fee(),
        );
        $member->save();

        return $member;
    }
}
