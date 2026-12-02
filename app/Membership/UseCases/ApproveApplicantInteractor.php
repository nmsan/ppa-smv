<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPlan;
use App\Membership\UseCases\Contracts\Notifier;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\ApproveApplicantRequest;
use Illuminate\Support\Facades\DB;

/**
 * The committee accepts a request and gives the next membership number. The
 * secretary approves anyone; a batch representative only their own batch.
 */
final readonly class ApproveApplicantInteractor
{
    public function __construct(private BatchAccess $access, private Notifier $notifier) {}

    public function execute(User $user, string $applicantId, ApproveApplicantRequest $request): Member
    {
        $member = DB::transaction(function () use ($user, $applicantId, $request): Member {
            $member = Member::query()->lockForUpdate()->find($applicantId) ?? throw MembershipException::applicantNotFound();

            if (! $this->access->canApprove($user, $member)) {
                throw MembershipException::notYourBatch();
            }

            $plan = $request->category ? (MembershipPlan::for($request->category) ?? throw MembershipException::planNotFound()) : null;
            $member->approve(Member::nextNumber(), $user, $plan);
            $member->save();

            return $member;
        });

        $this->notifier->notifyMember($member->id, 'membership.approved', [
            'membership_number' => $member->membership_number,
            'category' => $member->category->value,
            'fee' => $member->fee()?->format(),
        ]);

        return $member;
    }
}
