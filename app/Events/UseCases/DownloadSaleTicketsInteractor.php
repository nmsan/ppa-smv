<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Contracts\TicketRenderer;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Responses\TicketFile;
use App\IAM\Entities\Models\User;

/** Every ticket of a sale in one PDF, for the seller to send or print. */
final readonly class DownloadSaleTicketsInteractor
{
    public function __construct(private EventAccess $access, private TicketCards $cards, private TicketRenderer $renderer) {}

    public function execute(User $user, string $saleId): TicketFile
    {
        $sale = TicketSale::query()->with('event')->find($saleId) ?? throw EventsException::saleNotFound();
        if (! $this->access->canManage($user, $sale->event)) {
            throw EventsException::notYourEvent();
        }

        $cards = $sale->tickets()->orderBy('number')->get()->map(fn ($t) => $this->cards->for($t))->values()->all();
        $name = trim((string) preg_replace('/[^\pL\pN ,.()-]+/u', '', "{$sale->event->name} - {$sale->buyer_name}"));

        return new TicketFile("{$name}.pdf", 'application/pdf', $this->renderer->pdf($cards));
    }
}
