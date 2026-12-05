<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Events\Entities\Models\Event;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\IAM\Entities\Models\User;

/** The events money was raised for, latest first, with what each raised. */
final readonly class ListFundraisingEventsInteractor
{
    use RequiresTreasurer;

    /** @return list<array{id: string, name: string, held_on: ?string, sponsorship_cents: int, donation_cents: int, supporters: int, linked_event: ?array{id: string, name: string}}> */
    public function execute(User $user): array
    {
        $this->authorise($user);

        // The event each one belongs to, when it is run from an event's page (Events phase 5).
        $linked = Event::query()->whereNotNull('fundraising_event_id')->get(['id', 'name', 'fundraising_event_id'])->keyBy('fundraising_event_id');
        $byEvent = Contribution::query()->counting()->whereNotNull('event_id')->get()->groupBy('event_id');

        return FundraisingEvent::query()->orderByDesc('held_on')->orderBy('name')->get()
            ->map(function (FundraisingEvent $e) use ($byEvent, $linked): array {
                $lines = $byEvent->get($e->id, collect());

                return [
                    'id' => $e->id,
                    'name' => $e->name,
                    'held_on' => $e->held_on?->format('Y-m-d'),
                    'sponsorship_cents' => (int) $lines->where('type', ContributionType::Sponsorship)->sum('amount_cents'),
                    'donation_cents' => (int) $lines->where('type', ContributionType::Donation)->sum('amount_cents'),
                    'supporters' => $lines->pluck('supporter_id')->unique()->count(),
                    'linked_event' => $linked->has($e->id) ? ['id' => $linked[$e->id]->id, 'name' => $linked[$e->id]->name] : null,
                ];
            })->all();
    }
}
