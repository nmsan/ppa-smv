<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketOrder;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\NameGuestsRequest;

/** An online buyer names their guests from their order page; the order's code is the key. */
final readonly class NameOrderGuestsInteractor
{
    public function __construct(private GuestNames $names) {}

    public function execute(string $code, NameGuestsRequest $request): void
    {
        $order = TicketOrder::query()->withCode($code)->with('sale')->first() ?? throw EventsException::orderNotFound();
        if ($order->sale === null) {
            throw EventsException::orderNotFound();
        }

        $this->names->name($order->sale, $request);
    }
}
