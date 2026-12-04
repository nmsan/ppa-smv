<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketType;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\TicketTypeRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Changes a ticket type, or takes it off sale. A type is never deleted once it exists: sold tickets point to it. */
final readonly class UpdateTicketTypeInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $typeId, TicketTypeRequest $request): TicketType
    {
        return DB::transaction(function () use ($user, $eventId, $typeId, $request): TicketType {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->ensureNotOver();
            $type = $event->ticketTypes()->whereKey($typeId)->first() ?? throw EventsException::ticketTypeNotFound();

            $type->revise($request->name, $request->price(), $request->people, $request->quantity,
                $request->membersOnly, $request->onSale, $request->colour);
            $type->save();

            return $type;
        });
    }
}
