<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\LinkFundraisingEventRequest;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\IAM\Entities\Models\User;

/**
 * Joins an event to a fundraising event that already exists in Fundraising,
 * so its past sponsorships and donations show on the event. The treasurer's
 * choice, like creating events. Each fundraising event belongs to one event.
 */
final readonly class LinkFundraisingEventInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, LinkFundraisingEventRequest $request): Event
    {
        if (! $this->access->canCreateEvents($user)) {
            throw EventsException::onlyTreasurer();
        }
        $event = $this->managedEvent($user, $eventId);
        if ($event->fundraising_event_id !== null) {
            throw EventsException::alreadyLinked();
        }
        $fundraising = FundraisingEvent::query()->find($request->fundraisingEventId) ?? throw EventsException::fundraisingEventNotFound();
        $other = Event::query()->where('fundraising_event_id', $fundraising->id)->first();
        if ($other !== null) {
            throw EventsException::fundraisingEventTaken($other->name);
        }

        $event->fundraising_event_id = $fundraising->id;
        $event->save();

        return $event;
    }
}
