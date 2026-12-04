<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\UseCases\Concerns\FindsGateEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\AdmitTicketRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lets a ticket's holder in. The ticket row is locked, so the same ticket
 * scanned at two entrances at once is admitted only once.
 */
final readonly class AdmitTicketInteractor
{
    use FindsGateEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, AdmitTicketRequest $request): Ticket
    {
        $event = $this->gateEvent($user, $eventId);
        $event->ensureGateOpen(CarbonImmutable::now());

        return DB::transaction(function () use ($user, $event, $request): Ticket {
            $query = Ticket::query()->lockForUpdate();
            $ticket = $request->ticketId !== null
                ? $query->find($request->ticketId)
                : $query->withCode((string) $request->code)->first();

            if ($ticket === null) {
                throw EventsException::notATicket();
            }
            if ($ticket->event_id !== $event->id) {
                throw EventsException::wrongEvent($ticket->event->name);
            }

            $ticket->admit($user);
            $ticket->save();

            return $ticket;
        });
    }
}
