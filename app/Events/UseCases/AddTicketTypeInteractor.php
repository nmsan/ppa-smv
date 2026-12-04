<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketType;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\TicketTypeRequest;
use App\IAM\Entities\Models\User;

final readonly class AddTicketTypeInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, TicketTypeRequest $request): TicketType
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();

        $type = TicketType::define($event, $request->name, $request->price(), $request->people, $request->quantity,
            $request->membersOnly, $request->colour);
        $type->on_sale = $request->onSale;
        $type->save();

        return $type;
    }
}
