<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\CancelEventRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Calls an event off. Cancelling leads to refunds, so it stays with the
 * treasurer, as voiding does. Everyone holding a ticket, and the event's
 * admins, are told why.
 */
final readonly class CancelEventInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventNotices $notices) {}

    public function execute(User $user, string $eventId, CancelEventRequest $request): Event
    {
        if (! $this->access->canCancel($user)) {
            throw EventsException::onlyTreasurerCancels();
        }

        $event = DB::transaction(function () use ($user, $eventId, $request): Event {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->cancel($request->reason, $user, CarbonImmutable::now());
            $event->save();

            return $event;
        });

        $this->notices->eventCancelled($event);

        return $event;
    }
}
