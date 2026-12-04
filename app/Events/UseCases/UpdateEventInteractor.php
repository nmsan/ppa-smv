<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\EventDetailsRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves an event's details. Moving the date or venue once tickets have been
 * sold tells every ticket holder, so nobody turns up on the wrong day.
 */
final readonly class UpdateEventInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventNotices $notices) {}

    public function execute(User $user, string $eventId, EventDetailsRequest $request): Event
    {
        [$event, $oldStartsAt, $oldVenue] = DB::transaction(function () use ($user, $eventId, $request): array {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $oldStartsAt = $event->starts_at;
            $oldVenue = $event->venue;
            $event->describe($request->name, $request->startsAt(), $request->venue, $request->description,
                $request->salesCloseAt(), $request->capacity);
            $event->classify($request->category ?? $event->category, $request->visibility ?? $event->visibility);
            $event->save();

            return [$event, $oldStartsAt, $oldVenue];
        });

        $moved = ! $event->starts_at->equalTo($oldStartsAt) || $event->venue !== $oldVenue;
        if ($moved && $event->status !== EventStatus::Draft) {
            $this->notices->eventRescheduled($event, $oldStartsAt, $oldVenue);
        }

        return $event;
    }
}
