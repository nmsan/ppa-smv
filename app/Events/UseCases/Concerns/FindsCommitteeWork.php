<?php

declare(strict_types=1);

namespace App\Events\UseCases\Concerns;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventTask;
use App\Events\UseCases\Exceptions\EventsException;

/** Someone on an event's committee, or one of its tasks, looked up within that event only. */
trait FindsCommitteeWork
{
    private function committeeRow(Event $event, string $id): EventCommitteeMember
    {
        return EventCommitteeMember::query()->where('event_id', $event->id)->find($id)
            ?? throw EventsException::committeeMemberNotFound();
    }

    /** A task can only go to someone still on this event's committee. */
    private function assignable(Event $event, ?string $id): ?EventCommitteeMember
    {
        if ($id === null) {
            return null;
        }

        return EventCommitteeMember::query()->where('event_id', $event->id)->current()->find($id)
            ?? throw EventsException::notOnCommittee();
    }

    private function eventTask(Event $event, string $id, bool $lock = false): EventTask
    {
        return EventTask::query()->where('event_id', $event->id)->when($lock, fn ($q) => $q->lockForUpdate())->find($id)
            ?? throw EventsException::taskNotFound();
    }
}
