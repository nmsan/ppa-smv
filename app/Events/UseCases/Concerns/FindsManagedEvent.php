<?php

declare(strict_types=1);

namespace App\Events\UseCases\Concerns;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\EventAccess;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;

/** The event, if this person looks after it. Needs an EventAccess $access on the interactor. */
trait FindsManagedEvent
{
    private function managedEvent(User $user, string $eventId, bool $lock = false): Event
    {
        $event = Event::query()->when($lock, fn ($q) => $q->lockForUpdate())->find($eventId)
            ?? throw EventsException::eventNotFound();

        if (! $this->access->canManage($user, $event)) {
            throw EventsException::notYourEvent();
        }

        return $event;
    }
}
