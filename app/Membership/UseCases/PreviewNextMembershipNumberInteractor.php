<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\Models\Member;

/** For the approval dialog: the number the next approval would get. The real one is issued when approving. */
final readonly class PreviewNextMembershipNumberInteractor
{
    public function execute(): MembershipNumber
    {
        return Member::nextNumber();
    }
}
