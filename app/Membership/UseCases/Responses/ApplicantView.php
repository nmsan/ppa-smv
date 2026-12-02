<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Responses;

use App\Membership\Entities\Models\Member;

/** What the admin screen may show about an applicant. Deliberately excludes the NIC. */
final readonly class ApplicantView
{
    public function __construct(
        public string $id,
        public string $fullName,
        public ?string $email,
        public ?int $olYear,
        public ?int $alYear,
        public ?int $batchKey,
        public string $appliedAt,
        public bool $canApprove,
        public string $category,
        public ?int $feeCents,
        public ?string $phone,
    ) {}

    public static function from(Member $member, bool $canApprove): self
    {
        return new self(
            $member->id,
            $member->full_name,
            $member->email,
            $member->ol_year,
            $member->al_year,
            $member->batch_key,
            $member->applied_at->format('Y-m-d'),
            $canApprove,
            $member->category->value,
            $member->fee_cents,
            $member->phone,
        );
    }
}
