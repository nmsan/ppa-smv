<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventPlans;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;

/** Takes a line off the run sheet. The activity log keeps what it said. */
final readonly class DeleteScheduleItemInteractor
{
    use FindsEventPlans, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $itemId): void
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();
        $this->scheduleItem($event, $itemId)->delete();
    }
}
