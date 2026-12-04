<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\EventDetailsRequest;
use App\IAM\Entities\Models\User;

/** A new event, as a draft: ticket types are added before sales open. */
final readonly class CreateEventInteractor
{
    public function __construct(private EventAccess $access) {}

    public function execute(User $user, EventDetailsRequest $request): Event
    {
        if (! $this->access->canCreateEvents($user)) {
            throw EventsException::onlyTreasurer();
        }

        $event = Event::plan($request->name, $request->startsAt(), $request->venue, $request->description,
            $request->salesCloseAt(), $request->capacity, $user);
        $event->classify($request->category ?? $event->category, $request->visibility ?? $event->visibility);
        $event->save();

        return $event;
    }
}
