<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Batch;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\UpdateMyDetailsRequest;

/** A member or applicant updates their own details. The Member decides what is locked. */
final readonly class UpdateMyDetailsInteractor
{
    public function execute(User $user, UpdateMyDetailsRequest $request): Member
    {
        $member = Member::query()->where('user_id', $user->id)->first() ?? throw MembershipException::noMembershipYet();

        // After approval the name, NIC and batch are kept as they are, whatever was sent.
        $locked = $member->isLocked();
        $nic = $locked ? $member->nic : Member::normaliseNic($request->nic);

        if (! $locked && $nic !== null && $nic !== $member->nic && Member::query()->withNic($nic)->whereKeyNot($member->id)->exists()) {
            throw MembershipException::nicBelongsToAnotherMember('Please contact the secretary.');
        }

        $member->changeOwnDetails(
            $locked ? $member->full_name : $request->fullName,
            $request->email,
            $request->phone,
            $request->whatsapp,
            $nic,
            $locked ? $member->batch() : ($request->olYear || $request->alYear ? Batch::of($request->olYear, $request->alYear) : null),
            $request->country,
        );
        $member->save();

        return $member;
    }
}
