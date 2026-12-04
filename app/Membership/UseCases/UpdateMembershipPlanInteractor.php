<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\Models\MembershipPlan;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\UpdateMembershipPlanRequest;

/** The treasurer changes a plan's name, fee or whether it takes new requests. Requests already made keep their fee. */
final readonly class UpdateMembershipPlanInteractor
{
    public function execute(User $user, string $category, UpdateMembershipPlanRequest $request): MembershipPlan
    {
        if (! $user->holds(Role::Treasurer, Role::SuperAdmin)) {
            throw MembershipException::onlyTreasurer();
        }

        $known = MembershipCategory::tryFrom($category) ?? throw MembershipException::planNotFound();
        $plan = MembershipPlan::for($known) ?? throw MembershipException::planNotFound();

        $plan->change($request->name, $request->nameSi, Money::fromCents($request->feeCents()), $request->active);
        $plan->save();

        return $plan;
    }
}
