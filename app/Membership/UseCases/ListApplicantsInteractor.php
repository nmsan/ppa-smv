<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Responses\ApplicantView;

/** Applicants waiting for approval. Batch representatives see only their own batch. */
final readonly class ListApplicantsInteractor
{
    public function __construct(private BatchAccess $access) {}

    /** @return list<ApplicantView> */
    public function execute(User $user): array
    {
        if (! $this->access->canReviewApplicants($user)) {
            throw MembershipException::cannotReviewApplicants();
        }

        $batch = $this->access->batchShownTo($user);

        return Member::query()
            ->applicants()
            ->when(! $this->access->seesAllBatches($user), fn ($q) => $q->where('batch_key', $batch))
            ->orderBy('applied_at')
            ->get()
            ->map(fn (Member $applicant) => ApplicantView::from($applicant, $this->access->canApprove($user, $applicant)))
            ->all();
    }
}
