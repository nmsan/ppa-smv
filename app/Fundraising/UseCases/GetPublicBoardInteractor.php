<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\Supporter;

/**
 * The public sponsors or donors page: each supporter who agreed to be shown,
 * with their total of one type broken down by event. Their member photo shows
 * too, since they agreed to be listed.
 */
final readonly class GetPublicBoardInteractor
{
    /** @return list<array{name: string, avatar: ?string, note: ?string, total_cents: int, events: list<array{name: string, cents: int}>, first_received: ?string}> */
    public function execute(ContributionType $type): array
    {
        // Anonymous gifts count in the treasurer's figures, never on the public board.
        $bySupporter = Contribution::query()->counting()->where('type', $type)->where('anonymous', false)->with('event:id,name')->get()->groupBy('supporter_id');
        $general = GetSupporterAccountInteractor::GENERAL[$type->value];

        return Supporter::query()->with('member:id,batch_key,user_id', 'member.user:id,avatar_path')->where('show_publicly', true)->get()
            ->map(function (Supporter $s) use ($bySupporter, $general): array {
                $lines = $bySupporter->get($s->id, collect());

                return [
                    'name' => $s->name,
                    'avatar' => $s->avatar(),
                    'note' => $s->noteShown(),
                    'total_cents' => (int) $lines->sum('amount_cents'),
                    'events' => $lines->groupBy(fn (Contribution $c) => $c->event?->name ?? $general)
                        ->map(fn ($g, $name) => ['name' => $name, 'cents' => (int) $g->sum('amount_cents')])
                        ->sortByDesc('cents')->values()->all(),
                    'first_received' => $lines->min(fn (Contribution $c) => $c->received_on?->format('Y-m-d')),
                ];
            })
            ->filter(fn (array $row) => $row['total_cents'] > 0)
            ->sortByDesc('total_cents')->values()->all();
    }
}
