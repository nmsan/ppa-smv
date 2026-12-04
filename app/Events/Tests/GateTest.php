<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\PaymentMethod;
use App\Events\UseCases\AdmitTicketInteractor;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\GetGateInteractor;
use App\Events\UseCases\Requests\AdmitTicketRequest;
use App\Events\UseCases\Requests\GateSearchRequest;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** The gate: each ticket lets one person in, once, on the day. */
final class GateTest extends TestCase
{
    private Event $event;

    /** @var list<Ticket> */
    private array $tickets;

    private User $sunil;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-03-15 18:30');
        $this->sunil = User::factory()->create(['name' => 'Sunil Fernando']);
        $this->sunil->assignRole(Role::CommitteeMember->value);
        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), null, null, null, null, $this->sunil);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $couple = TicketType::define($this->event, 'Couple', Money::fromRupees(15000), 2, null, false);
        $couple->save();
        $sale = TicketSale::record($this->event, 'Ruwan Dias', '0771234567', null, null, PaymentMethod::Cash, null, null, [[$couple, 1]], null);
        $sale->save();
        $this->tickets = $sale->issueTickets();
    }

    private function admit(string $code): Ticket
    {
        return app(AdmitTicketInteractor::class)->execute($this->sunil, $this->event->id, AdmitTicketRequest::from(['code' => $code]));
    }

    #[Test]
    public function when_a_ticket_is_admitted_then_the_time_and_who_admitted_it_are_kept(): void
    {
        $ticket = $this->admit($this->tickets[0]->code)->fresh();

        $this->assertSame('2027-03-15 18:30', $ticket->admitted_at->format('Y-m-d H:i'));
        $this->assertSame($this->sunil->id, $ticket->admitted_by);
    }

    #[Test]
    public function when_a_ticket_is_admitted_twice_then_the_first_admission_stands(): void
    {
        $this->admit($this->tickets[0]->code);
        CarbonImmutable::setTestNow('2027-03-15 21:00');

        try {
            $this->admit($this->tickets[0]->code);
            $this->fail('A second admission should be refused.');
        } catch (EventsException $e) {
            $this->assertSame('T-0001 was already admitted at 6:30 pm by Sunil Fernando.', $e->getMessage());
        }
        $this->assertSame('18:30', $this->tickets[0]->fresh()->admitted_at->format('H:i'));
    }

    #[Test]
    public function when_one_ticket_of_a_couple_is_admitted_then_the_other_still_lets_someone_in(): void
    {
        $this->admit($this->tickets[0]->code);

        $this->assertSame('T-0002', $this->admit($this->tickets[1]->code)->label());
    }

    #[Test]
    public function when_an_admitted_ticket_is_changed_otherwise_then_it_is_refused(): void
    {
        $ticket = $this->admit($this->tickets[0]->code)->fresh();

        $this->expectExceptionObject(EventsException::ticketsAreFixed());
        $ticket->number = 99;
        $ticket->save();
    }

    #[Test]
    public function when_the_gate_window_is_checked_then_it_runs_from_the_event_day_until_noon_the_next_day(): void
    {
        $this->assertFalse($this->event->gateIsOpen(CarbonImmutable::parse('2027-03-14 23:59')));
        $this->assertTrue($this->event->gateIsOpen(CarbonImmutable::parse('2027-03-15 00:00')));
        $this->assertTrue($this->event->gateIsOpen(CarbonImmutable::parse('2027-03-16 11:59')));
        $this->assertFalse($this->event->gateIsOpen(CarbonImmutable::parse('2027-03-16 12:00')));
    }

    /** @return list<string> ticket numbers the gate search finds */
    private function search(string $text): array
    {
        $page = app(GetGateInteractor::class)->execute($this->sunil, $this->event->id, GateSearchRequest::from(['q' => $text]));

        return array_column($page['matches'], 'number');
    }

    #[Test]
    public function when_the_phone_was_typed_with_spaces_then_the_gate_still_finds_it(): void
    {
        $this->tickets[0]->sale->forceFill(['buyer_phone' => '077 123-4567'])->saveQuietly();

        $this->assertSame(['T-0001', 'T-0002'], $this->search('0771234567'));
        $this->assertSame(['T-0001', 'T-0002'], $this->search('+94 77 123 4567'));
    }

    #[Test]
    public function when_the_search_has_like_wildcards_then_they_match_only_themselves(): void
    {
        $this->assertSame([], $this->search('__'));
        $this->assertSame([], $this->search('%%'));
    }
}
