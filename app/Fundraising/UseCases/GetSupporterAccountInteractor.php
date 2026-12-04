<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\IAM\Entities\Models\User;

/** One supporter's account: details, member link, totals by event and the whole ledger, voided lines included. */
final readonly class GetSupporterAccountInteractor
{
    use RequiresTreasurer;

    public const GENERAL = ['sponsorship' => 'General sponsorship', 'donation' => 'General donation'];

    /** @return array<string, mixed> */
    public function execute(User $user, string $supporterId): array
    {
        $this->authorise($user);
        $s = Supporter::query()->with('member.user:id,avatar_path')->find($supporterId) ?? throw FundraisingException::supporterNotFound();

        $lines = $s->contributions()->with(['event:id,name', 'recorder:id,name', 'voider:id,name'])
            ->orderByDesc('received_on')->orderByDesc('created_at')->get();
        $counting = $lines->whereNull('voided_at');

        return [
            'supporter' => [
                'id' => $s->id, 'name' => $s->name, 'kind' => $s->kind->value, 'contact_name' => $s->contact_name, 'phone' => $s->phone,
                'email' => $s->email, 'public_note' => $s->public_note, 'notes' => $s->notes, 'show_publicly' => $s->show_publicly,
            ],
            'member' => $s->member ? [
                'number' => $s->member->membership_number,
                'name' => $s->member->full_name,
                'avatar' => $s->avatar(),
                'batch' => $s->member->batch_key,
                'status' => $s->member->status->value,
            ] : null,
            'total_cents' => (int) $counting->sum('amount_cents'),
            'sponsorship_cents' => (int) $counting->where('type', ContributionType::Sponsorship)->sum('amount_cents'),
            'donation_cents' => (int) $counting->where('type', ContributionType::Donation)->sum('amount_cents'),
            'by_event' => $counting->groupBy(fn (Contribution $c) => $c->event?->name ?? self::GENERAL[$c->type->value])
                ->map(fn ($g, $name) => ['name' => $name, 'cents' => (int) $g->sum('amount_cents'), 'count' => $g->count()])
                ->sortByDesc('cents')->values()->all(),
            'contributions' => $lines->map(fn (Contribution $c) => [
                'id' => $c->id,
                'type' => $c->type->value,
                'event' => $c->event?->name,
                'cents' => $c->amount_cents,
                'received_on' => $c->received_on?->format('Y-m-d'),
                'reference' => $c->reference,
                'note' => $c->note,
                'recorded_by' => $c->recorder?->name,
                'voided' => $c->voided_at ? ['at' => $c->voided_at->toIso8601String(), 'by' => $c->voider?->name, 'reason' => $c->void_reason] : null,
            ])->all(),
        ];
    }
}
