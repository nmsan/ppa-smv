<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\AnnounceEventRequest;
use App\IAM\Entities\Models\User;

/**
 * Emails members that tickets are on sale. A member already told about this
 * event is not told again, so sending to a batch and later to everyone
 * reaches each person once.
 */
final readonly class AnnounceEventInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventAudience $audience, private EventNotices $notices) {}

    /** @return int how many members were told */
    public function execute(User $user, string $eventId, AnnounceEventRequest $request): int
    {
        $event = $this->managedEvent($user, $eventId);
        if ($event->status !== EventStatus::OnSale) {
            throw EventsException::announceOnlyOnSale();
        }

        $batch = $request->audience === 'batch' ? $request->batchKey : null;
        $recipients = $this->audience->recipients($event, $batch);
        if ($batch !== null && $recipients === [] && ! $this->audience->batchCanBeReached($batch)) {
            throw EventsException::nobodyInBatch($batch);
        }

        return $this->notices->announce($event, $recipients, $request->audienceKey(), $request->message);
    }
}
