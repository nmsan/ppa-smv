<?php

declare(strict_types=1);

namespace App\Events\UseCases\Concerns;

use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;

trait FindsCurrentMember
{
    /** "m118" finds M-118. Only members in good standing get member prices. */
    private function currentMember(string $typed): Member
    {
        try {
            $number = MembershipNumber::fromTyped($typed);
        } catch (MembershipException) {
            throw EventsException::noMemberWithNumber($typed);
        }

        return Member::query()->current()->where('membership_number', $number->value)->first()
            ?? throw EventsException::noMemberWithNumber($number->value);
    }

    /** The signed-in person's own membership, if it is in good standing. */
    private function signedInMember(?User $user): ?Member
    {
        return $user === null ? null : Member::query()->current()->where('user_id', $user->id)->first();
    }
}
