<?php

declare(strict_types=1);

namespace App\Events\UseCases\Concerns;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventDocument;
use App\Events\Entities\Models\EventScheduleItem;
use App\Events\UseCases\Exceptions\EventsException;

/** Finds an event's run sheet lines and documents, refusing those of another event. */
trait FindsEventPlans
{
    private function scheduleItem(Event $event, string $id): EventScheduleItem
    {
        return EventScheduleItem::query()->where('event_id', $event->id)->find($id)
            ?? throw EventsException::scheduleItemNotFound();
    }

    private function document(Event $event, string $id): EventDocument
    {
        return EventDocument::query()->where('event_id', $event->id)->find($id)
            ?? throw EventsException::documentNotFound();
    }

    /** Whoever looks after a line of the run sheet is on this event's committee. */
    private function lead(Event $event, ?string $id): ?EventCommitteeMember
    {
        if ($id === null) {
            return null;
        }

        return EventCommitteeMember::query()->where('event_id', $event->id)->current()->find($id)
            ?? throw EventsException::leadNotOnCommittee();
    }
}
