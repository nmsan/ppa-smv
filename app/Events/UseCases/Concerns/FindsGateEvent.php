<?php

declare(strict_types=1);

namespace App\Events\UseCases\Concerns;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\UseCases\EventAccess;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;

/** The event, if this person may work its gate. A draft event has no gate. Needs an EventAccess $access. */
trait FindsGateEvent
{
    private function gateEvent(User $user, string $eventId): Event
    {
        $event = Event::query()->find($eventId);
        if ($event === null || $event->status === EventStatus::Draft) {
            throw EventsException::eventNotFound();
        }
        if (! $this->access->canWorkGate($user, $event)) {
            throw EventsException::cannotWorkGate();
        }

        return $event;
    }
}
