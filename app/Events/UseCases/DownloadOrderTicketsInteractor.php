<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketOrder;
use App\Events\UseCases\Contracts\TicketRenderer;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Responses\TicketFile;

/** All of a paid online order's tickets in one PDF, for the buyer. */
final readonly class DownloadOrderTicketsInteractor
{
    public function __construct(private TicketCards $cards, private TicketRenderer $renderer) {}

    public function execute(string $code): TicketFile
    {
        $order = TicketOrder::query()->withCode($code)->with('event')->first();
        if ($order === null || $order->sale_id === null) {
            throw EventsException::orderNotFound();
        }

        $cards = Ticket::query()->where('sale_id', $order->sale_id)->orderBy('number')->get()
            ->map(fn (Ticket $t) => $this->cards->for($t))->values()->all();

        return new TicketFile(trim((string) preg_replace('/[^\pL\pN ,.()-]+/u', '', $order->event->name)).' tickets.pdf', 'application/pdf', $this->renderer->pdf($cards));
    }
}
