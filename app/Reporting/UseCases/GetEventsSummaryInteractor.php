<?php

declare(strict_types=1);

namespace App\Reporting\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\Ticket;
use App\Events\UseCases\EventAccess;
use App\Events\UseCases\EventStatement;
use App\IAM\Entities\Models\User;
use App\Reporting\UseCases\Requests\EventsSummaryRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * All events side by side for the committee and the AGM: each event in a
 * date range with its people, money and result; what is coming up; and a
 * line for each year. The treasurer sees every event, an event admin only
 * their own.
 */
final readonly class GetEventsSummaryInteractor
{
    public function __construct(private EventAccess $access, private EventStatement $statement) {}

    /** @return array<string, mixed> */
    public function execute(User $user, EventsSummaryRequest $request): array
    {
        $from = $request->fromDate();
        $to = $request->toDate();
        $rows = $this->rows($user, $from, $to);
        $counted = collect($rows)->where('status', '!=', EventStatus::Cancelled->value);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'events' => $rows,
            'totals' => [
                'events' => $counted->count(),
                'cancelled' => count($rows) - $counted->count(),
                'people' => (int) $counted->sum('people'),
                'admitted' => (int) $counted->sum('admitted'),
                'income_cents' => (int) $counted->sum('income_cents'),
                'expenses_cents' => (int) $counted->sum('expenses_cents'),
                'result_cents' => (int) $counted->sum('result_cents'),
            ],
            'upcoming' => $this->upcoming($user),
            'years' => $this->years($user),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function rows(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->access->eventsShownTo($user)->whereBetween('starts_at', [$from, $to])->orderBy('starts_at')->get()
            ->map(fn (Event $event) => $this->row($event))->values()->all();
    }

    /** @return array<string, mixed> */
    private function row(Event $event): array
    {
        $statement = $this->statement->for($event);
        $valid = Ticket::query()->where('event_id', $event->id)->valid();

        return [
            'id' => $event->id,
            'name' => $event->name,
            'starts_at' => $event->starts_at->format('Y-m-d H:i'),
            'status' => $event->status->value,
            'status_label' => $event->status->label(),
            'people' => (clone $valid)->count(),
            'admitted' => (clone $valid)->whereNotNull('admitted_at')->count(),
            'income_cents' => $statement['income']['actual_cents'],
            'expenses_cents' => $statement['expenses']['actual_cents'],
            'result_cents' => $statement['result']['actual_cents'],
            'outstanding_cents' => $statement['outstanding_cents'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function upcoming(User $user): array
    {
        return $this->access->eventsShownTo($user)
            ->whereIn('status', [EventStatus::Draft->value, EventStatus::OnSale->value, EventStatus::Closed->value])
            ->where('starts_at', '>=', CarbonImmutable::now())->orderBy('starts_at')->limit(5)->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'name' => $event->name,
                'starts_at' => $event->starts_at->format('Y-m-d H:i'),
                'status' => $event->status->value,
                'status_label' => $event->status->label(),
                'people' => $event->peopleSold(),
                'capacity' => $event->capacity,
                'places_left' => $event->placesLeft(),
            ])->values()->all();
    }

    /**
     * One line a year, newest first: events held, how many came and the net raised by held events.
     *
     * @return list<array<string, int>>
     */
    private function years(User $user): array
    {
        /** @var Collection<int, Event> $events */
        $events = $this->access->eventsShownTo($user)->where('status', '!=', EventStatus::Cancelled->value)->orderBy('starts_at')->get();

        return $events->groupBy(fn (Event $e) => (int) $e->starts_at->format('Y'))->map(function (Collection $group, int $year): array {
            $held = $group->filter(fn (Event $e) => $e->status === EventStatus::Held);

            return [
                'year' => $year,
                'events' => $group->count(),
                'held' => $held->count(),
                'admitted' => (int) Ticket::query()->whereIn('event_id', $held->pluck('id'))->valid()->whereNotNull('admitted_at')->count(),
                'raised_cents' => (int) $held->sum(fn (Event $e) => $this->statement->for($e)['result']['actual_cents']),
            ];
        })->sortKeysDesc()->values()->all();
    }
}
