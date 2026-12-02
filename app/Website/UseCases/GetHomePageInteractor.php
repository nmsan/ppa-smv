<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\Fundraising\UseCases\GetPublicGivingTotalsInteractor;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;

/**
 * The home page: the committee's content, upcoming events, the latest news,
 * and live figures from the treasurer's ledger and the member register
 * (never typed in by hand).
 */
final readonly class GetHomePageInteractor
{
    public function __construct(private GetPublicGivingTotalsInteractor $giving) {}

    /** @return array<string, mixed> */
    public function execute(): array
    {
        $news = SiteContent::get('news')['items'];
        $today = CarbonImmutable::today()->toDateString();

        $events = array_values(array_filter($news, fn (array $n) => $n['type'] === 'event' && ($n['date'] ?? '') >= $today));
        usort($events, fn (array $a, array $b) => strcmp($a['date'], $b['date']));

        // News and notices for the magazine grid: dated posts newest first, undated notices after.
        $posts = array_values(array_filter($news, fn (array $n) => $n['type'] !== 'event'));
        usort($posts, fn (array $a, array $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));

        $batches = Member::query()->current()->whereNotNull('batch_key')->selectRaw('min(batch_key) as first, max(batch_key) as last')->first();

        return [
            'home' => SiteContent::get('home'),
            'message' => SiteContent::get('principals')['message'],
            'events' => $events,
            'news' => array_slice($posts, 0, 3),
            'projects' => SiteContent::get('projects')['items'],
            'giving' => $this->giving->execute(),
            'batches' => $batches?->first !== null ? ['from' => (int) $batches->first, 'to' => (int) $batches->last] : null,
        ];
    }
}
