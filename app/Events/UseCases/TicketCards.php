<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\UseCases\Responses\TicketCard;

/** Builds what is printed on a ticket from the ticket, its type, its sale and its event. */
final class TicketCards
{
    public function for(Ticket $ticket): TicketCard
    {
        $ticket->loadMissing(['event', 'type', 'sale.member:id,membership_number']);
        $event = $ticket->event;
        $type = $ticket->type;

        return new TicketCard(
            url: url('/t/'.$ticket->code),
            number: $ticket->label(),
            status: match (true) {
                $ticket->isCancelled() => 'cancelled',
                $ticket->admitted_at !== null => 'admitted',
                default => 'valid',
            },
            admittedAt: $ticket->admitted_at,
            eventName: $event->name,
            venue: $event->venue,
            startsAt: $event->starts_at,
            description: $event->description,
            type: $type->name,
            colour: $type->colour ?? TicketCard::DEFAULT_COLOUR,
            place: $ticket->place,
            of: $type->people,
            holder: $ticket->holder_name ?? $ticket->sale->buyer_name,
            memberNumber: $ticket->sale->member?->membership_number,
            artworkPath: $type->artwork_path ?? $event->artwork_path,
        );
    }
}
