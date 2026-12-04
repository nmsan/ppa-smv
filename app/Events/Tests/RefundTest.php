<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\OrderStatus;
use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** A late payment whose places had gone is refunded once, with the refund's reference kept. */
final class RefundTest extends TestCase
{
    private TicketOrder $order;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), null, null, null, null, $this->treasurer);
        $event->status = EventStatus::OnSale;
        $event->save();
        $couple = TicketType::define($event, 'Couple', Money::fromRupees(15000), 2, null, false);
        $couple->save();
        $this->order = TicketOrder::place($event, 'Ruwan Dias', null, 'ruwan@example.test', null, [[$couple, 1]], CarbonImmutable::now()->addMinutes(15));
        $this->order->save();
    }

    #[Test]
    public function when_a_late_payment_is_refunded_then_who_when_and_the_reference_are_kept(): void
    {
        $this->order->markNeedsRefund();
        CarbonImmutable::setTestNow('2027-01-11 09:00');

        $this->order->markRefunded($this->treasurer, ' REF-88213 ', 'To the card');
        $this->order->save();

        $order = $this->order->fresh();
        $this->assertSame(OrderStatus::Refunded, $order->status);
        $this->assertSame('REF-88213', $order->refund_reference);
        $this->assertSame('To the card', $order->refund_note);
        $this->assertSame($this->treasurer->id, $order->refunded_by);
        $this->assertSame('2027-01-11 09:00', $order->refunded_at->format('Y-m-d H:i'));
    }

    #[Test]
    public function when_an_order_still_waiting_for_payment_is_refunded_then_it_is_refused(): void
    {
        $this->expectExceptionObject(EventsException::notAwaitingRefund());
        $this->order->markRefunded($this->treasurer, 'REF-1', null);
    }

    #[Test]
    public function when_a_refund_has_no_reference_then_it_is_refused(): void
    {
        $this->order->markNeedsRefund();

        $this->expectExceptionObject(EventsException::refundNeedsReference());
        $this->order->markRefunded($this->treasurer, '  ', null);
    }
}
