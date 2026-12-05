<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The Tasks tab: every task of the event, grouped by when it is due, with progress and who can be given work. */
final readonly class ListEventTasksInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header, private TaskRows $rows) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);
        $today = CarbonImmutable::today();
        $tasks = EventTask::query()->where('event_id', $event->id)->with('assignee.member')->get()
            ->sort(TaskRows::order(...))->values();

        return [
            ...$this->header->for($user, $event),
            'today' => $today->toDateString(),
            'progress' => ['done' => $tasks->filter->isDone()->count(), 'total' => $tasks->count()],
            'tasks' => $tasks->map(fn (EventTask $t) => $this->rows->row($t, $today))->all(),
            'people' => EventCommitteeMember::query()->where('event_id', $event->id)->current()->with('member')->get()
                ->map(fn (EventCommitteeMember $r) => [
                    'id' => $r->id,
                    'name' => $r->member->full_name,
                    'responsibility' => $r->responsibility,
                ])->sortBy('name')->values()->all(),
        ];
    }
}
