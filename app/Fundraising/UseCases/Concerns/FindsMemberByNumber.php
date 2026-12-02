<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases\Concerns;

use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;

trait FindsMemberByNumber
{
    /** "m-2" finds M-002. A number nobody holds is refused. */
    private function memberNumbered(string $typed): Member
    {
        try {
            $number = MembershipNumber::fromTyped($typed);
        } catch (MembershipException) {
            throw FundraisingException::noMemberWithNumber($typed);
        }

        return Member::query()->where('membership_number', $number->value)->first()
            ?? throw FundraisingException::noMemberWithNumber($typed);
    }
}
