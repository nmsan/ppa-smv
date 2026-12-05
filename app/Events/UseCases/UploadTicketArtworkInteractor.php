<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\TicketArtworkRequest;
use App\Foundation\UseCases\Contracts\ImageStore;
use App\IAM\Entities\Models\User;

/**
 * Puts artwork on an event's tickets, or on one ticket type's (which then
 * replaces the event's for that type). The file it replaces is deleted.
 * Returns the new file, or null when the artwork was removed.
 */
final readonly class UploadTicketArtworkInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private ImageStore $images) {}

    public function execute(User $user, string $eventId, TicketArtworkRequest $request): ?string
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();
        $owner = $request->ticketTypeId === null
            ? $event
            : ($event->ticketTypes()->whereKey($request->ticketTypeId)->first() ?? throw EventsException::ticketTypeNotFound());

        $path = $request->remove || $request->image === null ? null : $this->images->store($request->image, 'events/'.$event->id);
        $old = $owner->useArtwork($path);
        $owner->save();

        if ($old !== null) {
            $this->images->delete($old);
        }

        return $path;
    }
}
