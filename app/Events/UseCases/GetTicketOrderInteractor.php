<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketOrder;
use App\Events\UseCases\Exceptions\EventsException;

/**
 * The buyer's page for an online order: whether it is paid and, once it is,
 * every ticket's link. The order's code in the link is the key, as for a ticket.
 */
final readonly class GetTicketOrderInteractor
{
    /** @return array<string, mixed> */
    public function execute(string $code): array
    {
        $order = TicketOrder::query()->withCode($code)->with('event')->first() ?? throw EventsException::orderNotFound();
        $tickets = $order->sale_id === null ? collect() : Ticket::query()->where('sale_id', $order->sale_id)->with('type')->orderBy('number')->get();

        return [
            'order' => [
                'status' => $order->status->value,
                'buyer_name' => $order->buyer_name,
                'buyer_email' => $order->buyer_email,
                'total_cents' => $order->total_cents,
                'expires_at' => $order->expires_at->format('Y-m-d H:i'),
                'event' => [
                    'id' => $order->event->id,
                    'name' => $order->event->name,
                    'venue' => $order->event->venue,
                    'starts_at' => $order->event->starts_at->format('Y-m-d H:i'),
                ],
                'tickets' => $tickets->map(fn (Ticket $t) => [
                    'id' => $t->id,
                    'number' => $t->label(),
                    'type' => $t->type->name,
                    'place' => $t->place,
                    'of' => $t->type->people,
                    'cancelled' => $t->isCancelled(),
                    'admitted' => $t->admitted_at !== null,
                    'holder' => $t->holder_name ?? $order->buyer_name,
                    'url' => url('/t/'.$t->code),
                ])->values()->all(),
                'pdf_url' => $order->sale_id === null ? null : url('/orders/'.$code.'/tickets.pdf'),
                'names_url' => $order->sale_id === null ? null : url('/orders/'.$code.'/names'),
            ],
        ];
    }
}
