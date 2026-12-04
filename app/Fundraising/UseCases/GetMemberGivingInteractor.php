<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Supporter;

/** What a member has given, shown on their own My membership page. Null when they are not a supporter. */
final readonly class GetMemberGivingInteractor
{
    /** @return array{donation_cents: int, sponsorship_cents: int, count: int}|null */
    public function execute(string $memberId): ?array
    {
        $supporter = Supporter::query()->where('member_id', $memberId)->first();
        if (! $supporter) {
            return null;
        }
        $lines = $supporter->contributions()->counting()->get();

        return [
            'donation_cents' => (int) $lines->where('type', ContributionType::Donation)->sum('amount_cents'),
            'sponsorship_cents' => (int) $lines->where('type', ContributionType::Sponsorship)->sum('amount_cents'),
            'count' => $lines->count(),
        ];
    }
}
