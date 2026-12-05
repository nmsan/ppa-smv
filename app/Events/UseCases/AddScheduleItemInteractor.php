<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventScheduleItem;
use App\Events\UseCases\Concerns\FindsEventPlans;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\ScheduleItemRequest;
use App\IAM\Entities\Models\User;

/** Adds a line to the run sheet for the day. */
final readonly class AddScheduleItemInteractor
{
    use FindsEventPlans, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, ScheduleItemRequest $request): EventScheduleItem
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();

        return EventScheduleItem::query()->create([
            'event_id' => $event->id,
            'starts_at' => $request->startsAt,
            'ends_at' => $request->endsAt,
            'title' => $request->title,
            'notes' => $request->notes,
            'lead_id' => $this->lead($event, $request->leadId)?->id,
            'created_by' => $user->id,
        ]);
    }
}
