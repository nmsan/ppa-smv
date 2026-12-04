<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\IAM\Entities\Models\User;

/** Every supporter with their sponsorship and donation totals, largest first. Voided lines never count. */
final readonly class ListSupportersInteractor
{
    use RequiresTreasurer;

    /** @return list<array<string, mixed>> */
    public function execute(User $user): array
    {
        $this->authorise($user);

        $bySupporter = Contribution::query()->counting()->with('event:id,name')->get()->groupBy('supporter_id');

        return Supporter::query()->with('member:id,membership_number,batch_key,user_id', 'member.user:id,avatar_path')->orderBy('name')->get()
            ->map(function (Supporter $s) use ($bySupporter): array {
                $lines = $bySupporter->get($s->id, collect());

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'avatar' => $s->avatar(),
                    'kind' => $s->kind->value,
                    'member_number' => $s->member?->membership_number,
                    'note' => $s->noteShown(),
                    'show_publicly' => $s->show_publicly,
                    'sponsorship_cents' => (int) $lines->where('type', ContributionType::Sponsorship)->sum('amount_cents'),
                    'donation_cents' => (int) $lines->where('type', ContributionType::Donation)->sum('amount_cents'),
                    'total_cents' => (int) $lines->sum('amount_cents'),
                    'contributions' => $lines->count(),
                    'events' => $lines->map(fn (Contribution $c) => $c->event?->name)->filter()->unique()->values()->all(),
                    'last_received' => $lines->max(fn (Contribution $c) => $c->received_on?->format('Y-m-d')),
                ];
            })->sortByDesc('total_cents')->values()->all();
    }
}
