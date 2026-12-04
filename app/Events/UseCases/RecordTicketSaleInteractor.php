<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records one buyer's payment and issues their tickets. The event row is locked
 * for the whole sale, so two sellers cannot both sell the last places and
 * ticket numbers never clash.
 */
final readonly class RecordTicketSaleInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, RecordTicketSaleRequest $request): TicketSale
    {
        return DB::transaction(function () use ($user, $eventId, $request): TicketSale {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->ensureSelling(CarbonImmutable::now());

            $units = $request->unitsByType();
            $types = $event->ticketTypes()->whereKey(array_keys($units))->get()->keyBy('id');
            $member = $request->membershipNumber === null ? null : $this->currentMember($request->membershipNumber);

            $lines = [];
            $people = 0;
            foreach ($units as $typeId => $count) {
                /** @var ?TicketType $type */
                $type = $types->get($typeId) ?? throw EventsException::ticketTypeNotFound();
                if (! $type->on_sale) {
                    throw EventsException::typeNotOnSale($type->name);
                }
                if ($type->members_only && $member === null) {
                    throw EventsException::membersOnly($type->name);
                }
                $left = $type->unitsLeft();
                if ($left !== null && $count > $left) {
                    throw EventsException::soldOut($type->name, $left);
                }
                $lines[] = [$type, $count];
                $people += $count * $type->people;
            }

            $places = $event->placesLeft();
            if ($places !== null && $people > $places) {
                throw EventsException::overCapacity($places);
            }

            $sale = TicketSale::record($event, $request->buyerName, $request->buyerPhone, $request->buyerEmail, $member,
                $request->paymentMethod, $request->reference, $request->note, $lines, $user);
            $sale->save();
            $sale->issueTickets();

            return $sale;
        });
    }

    /** "m118" finds M-118. Only members in good standing get member prices. */
    private function currentMember(string $typed): Member
    {
        try {
            $number = MembershipNumber::fromTyped($typed);
        } catch (MembershipException) {
            throw EventsException::noMemberWithNumber($typed);
        }

        return Member::query()->current()->where('membership_number', $number->value)->first()
            ?? throw EventsException::noMemberWithNumber($number->value);
    }
}
