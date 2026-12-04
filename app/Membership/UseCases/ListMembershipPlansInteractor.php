<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\Membership\Entities\Models\MembershipPlan;
use App\Membership\UseCases\Responses\MembershipPlanView;

/** The plans and fees: all of them for the treasurer, only the open ones for the public and applicants. */
final readonly class ListMembershipPlansInteractor
{
    /** @return list<MembershipPlanView> */
    public function execute(bool $onlyOpen = true): array
    {
        return MembershipPlan::query()
            ->when($onlyOpen, fn ($q) => $q->where('active', true))
            ->orderBy('position')
            ->get()
            ->map(fn (MembershipPlan $plan) => MembershipPlanView::from($plan))
            ->all();
    }
}
