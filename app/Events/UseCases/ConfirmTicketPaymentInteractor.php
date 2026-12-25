<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Foundation\UseCases\Exceptions\PaymentException;
use App\Foundation\UseCases\Payments\PaymentOutcome;
use Illuminate\Support\Facades\DB;

/**
 * Settles an online order from what the gateway sent back. The buyer's return
 * and the gateway's own notice can both arrive, in either order, so settling
 * is done once: a settled order is returned as it is. Tickets are issued only
 * for a verified payment of the full amount, and emailed with a link back
 * to the order once it is settled.
 */
final readonly class ConfirmTicketPaymentInteractor
{
    public function __construct(private PaymentGateway $gateway, private TicketAvailability $availability, private TicketEmails $emails, private PlatformPostings $postings) {}

    /** @param  array<string, mixed>  $data  what the gateway sent */
    public function execute(array $data): TicketOrder
    {
        $result = $this->gateway->confirm($data);

        $issued = false;
        $order = DB::transaction(function () use ($result, &$issued): TicketOrder {
            $order = TicketOrder::query()->lockForUpdate()->find($result->orderId);
            if ($order === null || $order->payment_reference !== $result->reference) {
                throw PaymentException::unverified();
            }
            if ($result->outcome !== PaymentOutcome::Paid) {
                // A refusal never undoes a payment, nor an earlier refusal.
                if (! $order->isPending()) {
                    return $order;
                }
                $order->markUnpaid(cancelled: $result->outcome === PaymentOutcome::Cancelled);
                $order->save();

                return $order;
            }
            // Money taken for an order first cancelled or declined is not ignored: it is settled like a late payment.
            if (! $order->canTakePayment()) {
                return $order;
            }
            if (! $result->amount->equals($order->total())) {
                throw PaymentException::amountMismatch();
            }

            $event = Event::query()->lockForUpdate()->findOrFail($order->event_id);
            $lines = $this->linesOf($order);
            try {
                // The hold may have run out while the buyer paid; if the places went meanwhile, refund.
                $this->availability->ensureRoom($event, $lines, exceptOrderId: $order->id);
            } catch (EventsException) {
                $order->markNeedsRefund();
                $order->save();
                $this->postings->latePayment($order->setRelation('event', $event));

                return $order;
            }

            $sale = TicketSale::record($event, $order->buyer_name, $order->buyer_phone, $order->buyer_email, $order->member,
                PaymentMethod::Online, $result->reference, null, $lines, null);
            $sale->save();
            $sale->issueTickets();
            $this->postings->ticketSale($sale->setRelation('event', $event), null, null);
            $order->markPaid($sale);
            $order->save();
            $issued = true;

            return $order;
        });

        // Only the call that issued the tickets emails them, not a repeat of the same result.
        if ($issued && $order->buyer_email !== null) {
            $this->emails->send($order->sale, $order->buyer_email, url('/orders/'.$order->code));
        }

        return $order;
    }

    /**
     * The order's ticket types at the prices the buyer was asked to pay, which is
     * what they paid, even if a price changed while they were paying. The types
     * are not saved with those prices.
     *
     * @return list<array{TicketType, int}>
     */
    private function linesOf(TicketOrder $order): array
    {
        $types = TicketType::query()->whereKey(array_column($order->lines, 'ticket_type_id'))->get()->keyBy('id');

        return array_map(function (array $line) use ($types): array {
            $type = clone $types[$line['ticket_type_id']];
            $type->price_cents = $line['price_cents'];

            return [$type, $line['quantity']];
        }, $order->lines);
    }
}
