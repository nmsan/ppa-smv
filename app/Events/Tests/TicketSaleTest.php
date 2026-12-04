<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** A sale is a ledger line: issued once, only ever voided. Its tickets carry what was paid. */
final class TicketSaleTest extends TestCase
{
    private User $treasurer;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->save();
    }

    private function type(string $name, int $rupees, int $people = 1): TicketType
    {
        $type = TicketType::define($this->event, $name, Money::fromRupees($rupees), $people, null, false);
        $type->save();

        return $type;
    }

    /** @param  list<array{TicketType, int}>  $lines */
    private function sell(array $lines): TicketSale
    {
        $sale = TicketSale::record($this->event, 'Ruwan Dias', '0771234567', null, null, PaymentMethod::Cash, null, null, $lines, $this->treasurer);
        $sale->save();
        $sale->issueTickets();

        return $sale;
    }

    #[Test]
    public function when_a_sale_is_recorded_then_its_total_comes_from_the_ticket_types(): void
    {
        $sale = $this->sell([[$this->type('Couple', 15000, 2), 2], [$this->type('Member', 7500), 1]]);

        $this->assertSame(3750000, $sale->fresh()->total_cents);
        $this->assertSame(5, $sale->tickets()->count());
    }

    #[Test]
    public function when_a_group_price_does_not_divide_evenly_then_the_tickets_still_add_up_to_it(): void
    {
        $sale = $this->sell([[$this->type('Table', 1000, 3), 1]]);

        $prices = $sale->tickets()->orderBy('place')->pluck('price_cents')->all();
        $this->assertSame([33334, 33333, 33333], $prices);
    }

    #[Test]
    public function when_tickets_are_issued_then_they_are_numbered_in_order_for_the_event(): void
    {
        $couple = $this->type('Couple', 15000, 2);
        $this->sell([[$couple, 1]]);
        $second = $this->sell([[$couple, 1]]);

        $this->assertSame(['T-0003', 'T-0004'], $second->tickets()->orderBy('number')->get()->map->label()->all());
    }

    #[Test]
    public function when_a_ticket_is_looked_up_by_its_code_then_it_is_found_without_storing_the_code_plainly(): void
    {
        $ticket = $this->sell([[$this->type('Member', 7500), 1]])->tickets()->first();

        $this->assertNotSame($ticket->code, $ticket->getRawOriginal('code'));
        $this->assertTrue(Ticket::query()->withCode($ticket->code)->first()->is($ticket));
        $this->assertNull(Ticket::query()->withCode('not-a-ticket')->first());
    }

    #[Test]
    public function when_a_sale_is_changed_then_it_is_refused(): void
    {
        $sale = $this->sell([[$this->type('Member', 7500), 1]]);

        $this->expectExceptionObject(EventsException::salesAreFixed());
        $sale->update(['buyer_name' => 'Someone else']);
    }

    #[Test]
    public function when_a_sale_is_deleted_then_it_is_refused(): void
    {
        $sale = $this->sell([[$this->type('Member', 7500), 1]]);

        $this->expectExceptionObject(EventsException::salesAreFixed());
        $sale->delete();
    }

    #[Test]
    public function when_a_sale_is_voided_then_its_tickets_are_cancelled(): void
    {
        $sale = $this->sell([[$this->type('Couple', 15000, 2), 1]]);

        $sale->void(' Paid twice ', $this->treasurer);

        $this->assertSame('Paid twice', $sale->fresh()->void_reason);
        $this->assertSame(0, $sale->tickets()->valid()->count());
    }

    #[Test]
    public function when_a_sale_is_voided_twice_then_it_is_refused(): void
    {
        $sale = $this->sell([[$this->type('Member', 7500), 1]]);
        $sale->void('Paid twice', $this->treasurer);

        $this->expectExceptionObject(EventsException::alreadyVoided());
        $sale->void('Again', $this->treasurer);
    }

    #[Test]
    public function when_a_void_has_no_reason_then_it_is_refused(): void
    {
        $sale = $this->sell([[$this->type('Member', 7500), 1]]);

        $this->expectExceptionObject(EventsException::voidNeedsReason());
        $sale->void('  ', $this->treasurer);
    }

    #[Test]
    public function when_a_ticket_type_has_no_people_then_it_is_refused(): void
    {
        $this->expectExceptionObject(EventsException::needsPeople());
        TicketType::define($this->event, 'Nobody', Money::fromRupees(100), 0, null, false);
    }
}
