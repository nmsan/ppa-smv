<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\EventDetailsRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class UpdateEventInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, EventDetailsRequest $request): Event
    {
        return DB::transaction(function () use ($user, $eventId, $request): Event {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->describe($request->name, $request->startsAt(), $request->venue, $request->description,
                $request->salesCloseAt(), $request->capacity);
            $event->save();

            return $event;
        });
    }
}
