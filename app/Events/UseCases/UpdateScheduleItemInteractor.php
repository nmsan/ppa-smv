<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventScheduleItem;
use App\Events\UseCases\Concerns\FindsEventPlans;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\ScheduleItemRequest;
use App\IAM\Entities\Models\User;

/** Changes a line of the run sheet. Once the event is over the run sheet is kept as it was. */
final readonly class UpdateScheduleItemInteractor
{
    use FindsEventPlans, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $itemId, ScheduleItemRequest $request): EventScheduleItem
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();
        $item = $this->scheduleItem($event, $itemId);

        $item->fill([
            'starts_at' => $request->startsAt,
            'ends_at' => $request->endsAt,
            'title' => $request->title,
            'notes' => $request->notes,
            'lead_id' => $this->lead($event, $request->leadId)?->id,
        ])->save();

        return $item;
    }
}
