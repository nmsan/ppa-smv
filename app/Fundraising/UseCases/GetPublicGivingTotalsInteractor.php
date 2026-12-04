<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\Supporter;

/**
 * For the home page: everything raised, how many supporters gave it, and the
 * names of the largest supporters who agreed to be shown publicly.
 */
final readonly class GetPublicGivingTotalsInteractor
{
    /** @return array{raised_cents: int, supporters: int, shown: list<string>} */
    public function execute(int $names = 4): array
    {
        $bySupporter = Contribution::query()->counting()->groupBy('supporter_id')
            ->selectRaw('supporter_id, sum(amount_cents) as cents')->pluck('cents', 'supporter_id')->map(fn ($c) => (int) $c);

        $shown = Supporter::query()->where('show_publicly', true)->whereIn('id', $bySupporter->keys())->get(['id', 'name'])
            ->sortByDesc(fn (Supporter $s) => $bySupporter->get($s->id, 0))
            ->take($names)->pluck('name')->values()->all();

        return ['raised_cents' => (int) $bySupporter->sum(), 'supporters' => $bySupporter->count(), 'shown' => $shown];
    }
}
