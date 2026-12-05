<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventTask;
use Carbon\CarbonImmutable;

/**
 * "My event tasks" on a member's membership page: for each event whose
 * committee they are on, and which is not over, what they look after, who
 * coordinates it, and the tasks given to them. Empty when they are on no
 * committee, so the page shows nothing.
 */
final readonly class ListMyEventTasksInteractor
{
    public function __construct(private TaskRows $rows) {}

    /** @return list<array<string, mixed>> */
    public function execute(string $memberId): array
    {
        $today = CarbonImmutable::today();
        $places = EventCommitteeMember::query()->where('member_id', $memberId)->current()
            ->with(['event', 'tasks.assignee.member'])
            ->get()
            ->reject(fn (EventCommitteeMember $r) => $r->event->status->isOver())
            ->sortBy(fn (EventCommitteeMember $r) => $r->event->starts_at)
            ->values();

        return $places->map(function (EventCommitteeMember $r) use ($today): array {
            $coordinator = EventCommitteeMember::query()->where('event_id', $r->event_id)->current()
                ->where('is_coordinator', true)->with('member')->first();
            $tasks = $r->tasks->sort(TaskRows::order(...))->values();

            return [
                'event' => [
                    'id' => $r->event->id,
                    'name' => $r->event->name,
                    'starts_at' => $r->event->starts_at->format('Y-m-d H:i'),
                    'venue' => $r->event->venue,
                ],
                'responsibility' => $r->responsibility,
                'is_coordinator' => $r->is_coordinator,
                'coordinator' => $coordinator?->member->full_name,
                'open' => $tasks->reject->isDone()->count(),
                'tasks' => $tasks->map(fn (EventTask $t) => $this->rows->row($t, $today))->all(),
            ];
        })->all();
    }
}
