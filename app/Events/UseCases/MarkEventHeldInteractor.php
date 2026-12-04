<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** Records that the event took place. Its details, ticket types and sales are then kept as they are. */
final readonly class MarkEventHeldInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId): Event
    {
        $event = $this->managedEvent($user, $eventId);
        $event->markHeld(CarbonImmutable::now());
        $event->save();

        return $event;
    }
}
