<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\NameGuestsRequest;
use Illuminate\Support\Facades\DB;

/**
 * Names the guests on a sale's tickets, all or nothing. Only the sale's own
 * tickets can be named, whoever is asking: an order link must not reach
 * another buyer's tickets.
 */
final class GuestNames
{
    public function name(TicketSale $sale, NameGuestsRequest $request): void
    {
        $names = $request->byTicket();

        DB::transaction(function () use ($sale, $names): void {
            $tickets = $sale->tickets()->whereKey(array_keys($names))->lockForUpdate()->get()->keyBy('id');
            if ($tickets->count() !== count($names)) {
                throw EventsException::ticketNotFound();
            }

            foreach ($names as $id => $name) {
                $ticket = $tickets[$id];
                $ticket->nameHolder($name);
                $ticket->save();
            }
        });
    }
}
