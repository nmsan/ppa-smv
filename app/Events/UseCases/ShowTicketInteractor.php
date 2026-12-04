<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Responses\TicketCard;

/**
 * The ticket behind a link. Anyone holding the code may see it: the code is
 * the secret, so a wrong one is simply "not found".
 */
final readonly class ShowTicketInteractor
{
    public function __construct(private TicketCards $cards) {}

    public function execute(string $code): TicketCard
    {
        $ticket = Ticket::query()->withCode($code)->first() ?? throw EventsException::ticketNotFound();

        return $this->cards->for($ticket);
    }
}
