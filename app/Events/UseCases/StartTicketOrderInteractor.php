<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketOrder;
use App\Events\UseCases\Concerns\FindsCurrentMember;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\StartTicketOrderRequest;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Foundation\UseCases\Exceptions\PaymentException;
use App\Foundation\UseCases\Payments\PaymentRedirect;
use App\Foundation\UseCases\Payments\PaymentRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A buyer's online order: checks the choice, holds the places for a few
 * minutes and opens the payment. Returns where to send the buyer to pay.
 * A member buying while signed in needs no membership number: the order is
 * theirs, gets member prices and shows on their membership page.
 */
final readonly class StartTicketOrderInteractor
{
    use FindsCurrentMember;

    public function __construct(private TicketAvailability $availability, private PaymentGateway $gateway) {}

    public function execute(?User $user, string $eventId, StartTicketOrderRequest $request): PaymentRedirect
    {
        if (! $this->gateway->enabled()) {
            throw PaymentException::unavailable();
        }

        $order = DB::transaction(function () use ($user, $eventId, $request): TicketOrder {
            $event = Event::query()->lockForUpdate()->find($eventId);
            if ($event === null || $event->status === EventStatus::Draft) {
                throw EventsException::eventNotFound();
            }
            $event->ensureSelling(CarbonImmutable::now());
            if ($event->isMembersOnly() && $this->signedInMember($user) === null) {
                throw EventsException::membersEvent();
            }

            $member = $request->membershipNumber === null ? $this->signedInMember($user) : $this->currentMember($request->membershipNumber);
            $lines = $this->availability->linesFor($event, $request->unitsByType(), $member);

            $order = TicketOrder::place($event, $request->buyerName, $request->buyerPhone, $request->buyerEmail, $member, $lines,
                CarbonImmutable::now()->addMinutes((int) config('payments.hold_minutes')));
            $order->save();

            return $order;
        });

        $redirect = $this->gateway->checkout(new PaymentRequest(
            orderId: $order->id,
            amount: $order->total(),
            description: 'Tickets: '.Event::query()->whereKey($order->event_id)->value('name'),
            payerName: $order->buyer_name,
            payerEmail: $order->buyer_email,
            payerPhone: $order->buyer_phone,
            returnUrl: url('/payments/return'),
            notifyUrl: url('/payments/notify'),
        ));
        $order->payment_reference = $redirect->reference;
        $order->save();

        return $redirect;
    }
}
