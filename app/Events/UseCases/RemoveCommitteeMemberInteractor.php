<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Concerns\FindsCommitteeWork;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\RemoveCommitteeMemberRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes someone off an event's committee. Their open tasks go to the person
 * named, who is told, or are left for nobody so they show up as unassigned.
 * Tasks they finished stay theirs.
 */
final readonly class RemoveCommitteeMemberInteractor
{
    use FindsCommitteeWork, FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventNotices $notices) {}

    /** @return int how many open tasks were handed on or left unassigned */
    public function execute(User $user, string $eventId, string $committeeMemberId, RemoveCommitteeMemberRequest $request): int
    {
        /** @var list<EventTask> $handedOn */
        [$moved, $handedOn] = DB::transaction(function () use ($user, $eventId, $committeeMemberId, $request): array {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->ensureNotOver();
            $row = $this->committeeRow($event, $committeeMemberId);
            if (! $row->isCurrent()) {
                throw EventsException::committeeMemberNotFound();
            }
            $to = $request->reassignTo === $row->id ? throw EventsException::notOnCommittee() : $this->assignable($event, $request->reassignTo);

            $open = EventTask::query()->where('assignee_id', $row->id)->open()->get();
            foreach ($open as $task) {
                $task->assignee_id = $to?->id;
                $task->save();
            }

            $row->remove(CarbonImmutable::now());
            $row->save();

            return [$open->count(), $to instanceof EventCommitteeMember ? $open->all() : []];
        });

        foreach ($handedOn as $task) {
            $this->notices->taskAssigned($task->refresh());
        }

        return $moved;
    }
}
