<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\SendSaleTicketsRequest;
use App\IAM\Entities\Models\User;

/**
 * Sends a sale's tickets again, for a buyer who lost the email or gave a wrong
 * address. A corrected address is used for this email only: the sale, like
 * every sale, stays as it was recorded.
 */
final readonly class SendSaleTicketsInteractor
{
    public function __construct(private EventAccess $access, private TicketEmails $emails) {}

    /** @return string the address the tickets went to */
    public function execute(User $user, string $saleId, SendSaleTicketsRequest $request): string
    {
        $sale = TicketSale::query()->with('event')->find($saleId) ?? throw EventsException::saleNotFound();
        if (! $this->access->canManage($user, $sale->event)) {
            throw EventsException::notYourEvent();
        }
        if ($sale->isVoided()) {
            throw EventsException::voidedSaleNotSent();
        }

        $to = $request->email ?? $sale->buyer_email ?? throw EventsException::needsEmail();
        if (! $this->emails->send($sale, $to)) {
            throw EventsException::emailNotSent();
        }

        return $to;
    }
}
