<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\NameSaleGuestsInteractor;
use App\Events\UseCases\Requests\NameGuestsRequest;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** A guest's name on their ticket: tidied, cleared back to the buyer's, and fixed once the ticket is used. */
final class TicketNamesTest extends TestCase
{
    private User $treasurer;

    private TicketSale $sale;

    /** @var list<Ticket> */
    private array $tickets;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-03-15 18:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), null, null, null, null, $this->treasurer);
        $event->status = EventStatus::OnSale;
        $event->save();
        $couple = TicketType::define($event, 'Couple', Money::fromRupees(15000), 2, null, false);
        $couple->save();
        $this->sale = TicketSale::record($event, 'Ruwan Dias', '0771234567', null, null, PaymentMethod::Cash, null, null, [[$couple, 1]], null);
        $this->sale->save();
        $this->tickets = $this->sale->issueTickets();
    }

    /** @param  array<string, ?string>  $names  ticket id => name */
    private function nameGuests(array $names, ?TicketSale $sale = null): void
    {
        $lines = [];
        foreach ($names as $id => $name) {
            $lines[] = ['ticket_id' => $id, 'name' => $name];
        }
        app(NameSaleGuestsInteractor::class)->execute($this->treasurer, ($sale ?? $this->sale)->id, NameGuestsRequest::from(['names' => $lines]));
    }

    #[Test]
    public function when_a_guest_is_named_then_extra_spaces_are_tidied(): void
    {
        $this->nameGuests([$this->tickets[1]->id => '  Nadeesha   Dias ']);

        $this->assertSame('Nadeesha Dias', $this->tickets[1]->fresh()->holder_name);
    }

    #[Test]
    public function when_a_guest_name_is_cleared_then_the_ticket_carries_the_buyer_name_again(): void
    {
        $this->nameGuests([$this->tickets[1]->id => 'Nadeesha Dias']);
        $this->nameGuests([$this->tickets[1]->id => '']);

        $this->assertNull($this->tickets[1]->fresh()->holder_name);
    }

    #[Test]
    public function when_a_used_ticket_is_renamed_then_it_is_refused(): void
    {
        $ticket = $this->tickets[1]->fresh();
        $ticket->admit($this->treasurer);
        $ticket->save();

        $this->expectExceptionObject(EventsException::usedTicketKeepsName('T-0002'));
        $this->nameGuests([$ticket->id => 'Nadeesha Dias']);
    }

    #[Test]
    public function when_a_cancelled_ticket_is_renamed_then_it_is_refused(): void
    {
        $this->sale->void('Paid twice', $this->treasurer);

        $this->expectExceptionObject(EventsException::cancelledTicketKeepsName('T-0001'));
        $this->nameGuests([$this->tickets[0]->id => 'Nadeesha Dias']);
    }

    #[Test]
    public function when_one_name_is_refused_then_none_of_the_names_are_saved(): void
    {
        $ticket = $this->tickets[1]->fresh();
        $ticket->admit($this->treasurer);
        $ticket->save();

        try {
            $this->nameGuests([$this->tickets[0]->id => 'Ruwan D', $ticket->id => 'Nadeesha Dias']);
        } catch (EventsException) {
        }

        $this->assertNull($this->tickets[0]->fresh()->holder_name);
    }

    #[Test]
    public function when_a_ticket_of_another_sale_is_named_then_it_is_not_found(): void
    {
        $other = TicketSale::record($this->sale->event, 'Amali', '0711234567', null, null, PaymentMethod::Cash, null, null,
            [[TicketType::query()->firstOrFail(), 1]], null);
        $other->save();
        $theirs = $other->issueTickets();

        $this->expectExceptionObject(EventsException::ticketNotFound());
        $this->nameGuests([$theirs[0]->id => 'Someone']);
    }
}
