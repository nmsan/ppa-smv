<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Responses\MyMembershipView;

final readonly class GetMyMembershipInteractor
{
    public function execute(User $user): ?MyMembershipView
    {
        $member = Member::query()->where('user_id', $user->id)->first();

        return $member ? MyMembershipView::from($member) : null;
    }
}
