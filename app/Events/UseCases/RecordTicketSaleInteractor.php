<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketSale;
use App\Events\UseCases\Concerns\FindsCurrentMember;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records one buyer's payment and issues their tickets. The event row is locked
 * for the whole sale, so two sellers cannot both sell the last places and
 * ticket numbers never clash. The tickets are emailed once the sale is saved,
 * when the buyer gave an email.
 */
final readonly class RecordTicketSaleInteractor
{
    use FindsCurrentMember, FindsManagedEvent;

    public function __construct(private EventAccess $access, private TicketAvailability $availability, private TicketEmails $emails) {}

    public function execute(User $user, string $eventId, RecordTicketSaleRequest $request): TicketSale
    {
        $sale = DB::transaction(function () use ($user, $eventId, $request): TicketSale {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->ensureSelling(CarbonImmutable::now());

            $member = $request->membershipNumber === null ? null : $this->currentMember($request->membershipNumber);
            $lines = $this->availability->linesFor($event, $request->unitsByType(), $member);

            $sale = TicketSale::record($event, $request->buyerName, $request->buyerPhone, $request->buyerEmail, $member,
                $request->paymentMethod, $request->reference, $request->note, $lines, $user);
            $sale->save();
            $sale->issueTickets();

            return $sale;
        });

        if ($sale->buyer_email !== null) {
            $this->emails->send($sale, $sale->buyer_email);
        }

        return $sale;
    }
}
