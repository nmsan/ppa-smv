<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\NameGuestsRequest;
use App\IAM\Entities\Models\User;

/** A seller puts the guests' names on a sale's tickets, for a buyer who gives them at the desk. */
final readonly class NameSaleGuestsInteractor
{
    public function __construct(private EventAccess $access, private GuestNames $names) {}

    public function execute(User $user, string $saleId, NameGuestsRequest $request): TicketSale
    {
        $sale = TicketSale::query()->with('event')->find($saleId) ?? throw EventsException::saleNotFound();
        if (! $this->access->canManage($user, $sale->event)) {
            throw EventsException::notYourEvent();
        }

        $this->names->name($sale, $request);

        return $sale;
    }
}
