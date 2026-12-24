<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Concerns;

use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Events\Entities\Models\Event;
use App\IAM\Entities\Models\User;

/** The event whose fund is asked for, if the person may see it: those who see the books, or who manage the event. */
trait FindsEventFund
{
    private function eventFor(User $user, string $eventId): Event
    {
        $event = Event::query()->find($eventId) ?? throw AccountsException::eventNotFound();
        if (! $this->access->canSeeEventFund($user, $event)) {
            throw AccountsException::cannotSeeBooks();
        }

        return $event;
    }
}
