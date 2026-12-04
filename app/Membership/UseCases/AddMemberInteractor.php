<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Batch;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPlan;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\AddMemberRequest;
use Illuminate\Support\Facades\DB;

/**
 * The membership secretary (or a super admin) adds a member from the admin
 * portal, for people who join in person rather than through the website.
 */
final readonly class AddMemberInteractor
{
    public function __construct(private BatchAccess $access) {}

    public function execute(User $user, AddMemberRequest $request): Member
    {
        if (! $this->access->canEditMembers($user)) {
            throw MembershipException::onlySecretaryAdds();
        }

        $nic = Member::normaliseNic($request->nic);
        if ($nic !== null && Member::query()->withNic($nic)->exists()) {
            throw MembershipException::nicBelongsToAnotherMember('Search for them in the list instead.');
        }

        // Honorary membership has no plan and no fee; the others take the plan's current fee.
        $fee = MembershipPlan::for($request->category)?->fee();

        return DB::transaction(function () use ($user, $request, $nic, $fee): Member {
            $member = Member::addedBySecretary(
                $request->details($nic),
                Batch::of($request->olYear, $request->alYear),
                $request->category,
                $fee,
                $request->giveNumber ? Member::nextNumber() : null,
                $user,
            );
            $member->save();

            return $member;
        });
    }
}
