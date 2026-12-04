<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Batch;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPlan;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\SubmitApplicationRequest;

/** A signed-in past pupil asks to join. The committee approves; an office bearer then collects the fee. */
final readonly class SubmitApplicationInteractor
{
    public function execute(User $user, SubmitApplicationRequest $request): Member
    {
        if (Member::query()->where('user_id', $user->id)->exists()) {
            throw MembershipException::alreadyHasMembership();
        }
        if (Member::query()->withNic($request->nic)->exists()) {
            throw MembershipException::nicAlreadyApplied();
        }

        $plan = MembershipPlan::for($request->category) ?? throw MembershipException::chooseAPlan();

        $member = Member::applyFor(
            $user,
            $request->fullName,
            $request->email,
            $request->phone,
            $request->nic,
            Batch::of($request->olYear, $request->alYear),
            $plan,
        );
        $member->save();

        return $member;
    }
}
