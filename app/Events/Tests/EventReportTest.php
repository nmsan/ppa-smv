<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketType;
use App\Events\Testing\FakeReceiptStore;
use App\Events\Testing\FakeTicketMailer;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\ExportEventReportInteractor;
use App\Events\UseCases\ExportEventStatementPdfInteractor;
use App\Events\UseCases\GetEventReportInteractor;
use App\Events\UseCases\RecordEventExpenseInteractor;
use App\Events\UseCases\RecordTicketSaleInteractor;
use App\Events\UseCases\Requests\EventExpenseRequest;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\Events\UseCases\Requests\VoidTicketSaleRequest;
use App\Events\UseCases\VoidTicketSaleInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Reporting\UseCases\GetEventsSummaryInteractor;
use App\Reporting\UseCases\Requests\EventsSummaryRequest;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** An event's reports and downloads, and all events side by side. */
final class EventReportTest extends TestCase
{
    private Event $event;

    private TicketType $member;

    private TicketType $couple;

    private User $treasurer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-03-01 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::EventAdmin->value);

        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->event->admins()->attach($this->admin->id);
        $this->member = TicketType::define($this->event, 'Member', Money::fromRupees(7500), 1, 100, false);
        $this->member->save();
        $this->couple = TicketType::define($this->event, 'Couple', Money::fromRupees(14000), 2, null, false);
        $this->couple->save();

        $this->app->instance(TicketMailer::class, new FakeTicketMailer);
        $this->app->instance(ReceiptStore::class, new FakeReceiptStore);
    }

    private function sell(string $buyer, TicketType $type, int $quantity, string $method = 'cash'): string
    {
        return app(RecordTicketSaleInteractor::class)->execute($this->treasurer, $this->event->id, RecordTicketSaleRequest::from([
            'buyer_name' => $buyer,
            'buyer_phone' => '0771234567',
            'payment_method' => $method,
            'reference' => $method === 'bank_transfer' ? 'BOC-1' : null,
            'lines' => [['ticket_type_id' => $type->id, 'quantity' => $quantity]],
        ]))->id;
    }

    #[Test]
    public function when_the_report_opens_then_it_counts_people_and_money_by_ticket_type_and_payment(): void
    {
        $this->sell('Ruwan Dias', $this->member, 2);
        $this->sell('Kamala Perera', $this->couple, 1, 'bank_transfer');
        $voided = $this->sell('Mistake', $this->member, 1);
        app(VoidTicketSaleInteractor::class)->execute($this->treasurer, $voided, VoidTicketSaleRequest::from(['reason' => 'Typed twice']));

        $report = app(GetEventReportInteractor::class)->execute($this->admin, $this->event->id);

        $this->assertSame(4, $report['tickets']['people']);
        $this->assertSame(2900000, $report['tickets']['revenue_cents']);
        $this->assertSame(['name' => 'Member', 'price_cents' => 750000, 'people' => 2, 'revenue_cents' => 1500000, 'cancelled' => 1, 'left' => 98], $report['tickets']['types'][0]);
        $this->assertSame([['method' => 'Cash', 'sales' => 1, 'revenue_cents' => 1500000], ['method' => 'Bank transfer', 'sales' => 1, 'revenue_cents' => 1400000]],
            $report['tickets']['methods'], 'Biggest earner first.');
        $this->assertSame(['count' => 1, 'cents' => 750000], $report['payments']['voided_sales']);
        $this->assertNull($report['participation']['no_shows'], 'Nobody is a no-show before the event.');
    }

    #[Test]
    public function when_the_event_has_started_then_people_not_let_in_are_no_shows(): void
    {
        $this->sell('Ruwan Dias', $this->member, 2);
        $ticket = Ticket::query()->where('event_id', $this->event->id)->orderBy('number')->firstOrFail();
        CarbonImmutable::setTestNow('2027-03-15 19:30');
        $ticket->admit($this->admin);
        $ticket->save();

        $report = app(GetEventReportInteractor::class)->execute($this->admin, $this->event->id);
        $noShows = app(ExportEventReportInteractor::class)->execute($this->admin, $this->event->id, 'no-shows');

        $this->assertSame(1, $report['participation']['no_shows']);
        $this->assertSame([['hour' => '19:00', 'admitted' => 1]], $report['participation']['by_hour']);
        $this->assertSame('dinner-dance-2027-no-shows.csv', $noShows->filename);
        $this->assertCount(1, $noShows->rows);
        $this->assertSame(['T-0002', 'Member', '', 'Ruwan Dias', ''], $noShows->rows[0]);
    }

    #[Test]
    public function when_sales_are_exported_then_amounts_are_plain_numbers_and_voided_sales_say_why(): void
    {
        $this->sell('Ruwan Dias', $this->member, 2);
        $voided = $this->sell('Mistake', $this->member, 1);
        app(VoidTicketSaleInteractor::class)->execute($this->treasurer, $voided, VoidTicketSaleRequest::from(['reason' => 'Typed twice']));

        $sales = app(ExportEventReportInteractor::class)->execute($this->admin, $this->event->id, 'sales');

        $this->assertSame(['Date', 'Buyer', 'Paid by', 'Reference', 'People', 'Total', 'Voided'], $sales->headings);
        $this->assertSame(['2027-03-01 10:00', 'Ruwan Dias', 'Cash', '', '2', '15000.00', ''], $sales->rows[0]);
        $this->assertSame(['2027-03-01 10:00', 'Mistake', 'Cash', '', '0', '7500.00', 'Typed twice'], $sales->rows[1]);
    }

    #[Test]
    public function when_expenses_are_exported_then_each_says_whether_it_is_verified(): void
    {
        app(RecordEventExpenseInteractor::class)->execute($this->admin, $this->event->id, EventExpenseRequest::validateAndCreate([
            'amount' => '12,500', 'category' => 'decorations', 'payee' => 'Flower Shop', 'spent_on' => '2027-02-28', 'description' => 'Table flowers',
        ]));

        $expenses = app(ExportEventReportInteractor::class)->execute($this->treasurer, $this->event->id, 'expenses');

        $this->assertSame([['2027-02-28', 'Decorations', 'Flower Shop', 'Table flowers', '12500.00', 'No', '']], $expenses->rows);
    }

    #[Test]
    public function when_the_statement_is_downloaded_then_it_is_a_pdf(): void
    {
        $this->sell('Ruwan Dias', $this->member, 2);

        $file = app(ExportEventStatementPdfInteractor::class)->execute($this->treasurer, $this->event->id);

        $this->assertSame('dinner-dance-2027-statement.pdf', $file['filename']);
        $this->assertStringStartsWith('%PDF', $file['pdf']);
    }

    #[Test]
    public function when_someone_who_does_not_manage_the_event_asks_for_a_download_then_they_are_refused(): void
    {
        $other = User::factory()->create();
        $other->assignRole(Role::EventAdmin->value);

        $this->expectException(EventsException::class);
        app(ExportEventReportInteractor::class)->execute($other, $this->event->id, 'participants');
    }

    #[Test]
    public function when_events_are_summarised_then_an_event_admin_sees_only_their_own(): void
    {
        $this->sell('Ruwan Dias', $this->member, 2);
        $other = Event::plan('Sports meet 2027', CarbonImmutable::parse('2027-06-01 08:00'), 'School grounds', null, null, null, $this->treasurer);
        $other->save();
        $cancelled = Event::plan('Musical night', CarbonImmutable::parse('2027-05-01 18:00'), 'Hall', null, null, null, $this->treasurer);
        $cancelled->status = EventStatus::Cancelled;
        $cancelled->save();

        $all = app(GetEventsSummaryInteractor::class)->execute($this->treasurer, EventsSummaryRequest::validateAndCreate([]));
        $mine = app(GetEventsSummaryInteractor::class)->execute($this->admin, EventsSummaryRequest::validateAndCreate([]));

        $this->assertSame(['Dinner dance 2027', 'Musical night', 'Sports meet 2027'], array_column($all['events'], 'name'));
        $this->assertSame(['events' => 2, 'cancelled' => 1, 'people' => 2, 'admitted' => 0, 'income_cents' => 1500000, 'expenses_cents' => 0, 'result_cents' => 1500000], $all['totals']);
        $this->assertSame(['Dinner dance 2027'], array_column($mine['events'], 'name'));
        $this->assertSame(['Dinner dance 2027', 'Sports meet 2027'], array_column($all['upcoming'], 'name'));
        $this->assertSame([['year' => 2027, 'events' => 2, 'held' => 0, 'admitted' => 0, 'raised_cents' => 0]], $all['years']);
    }

    #[Test]
    public function when_a_date_range_is_given_then_only_events_in_it_are_summarised(): void
    {
        $summary = app(GetEventsSummaryInteractor::class)->execute($this->treasurer, EventsSummaryRequest::validateAndCreate(['from' => '2027-04-01', 'to' => '2027-12-31']));

        $this->assertSame([], $summary['events']);
        $this->assertSame('2027-04-01', $summary['from']);
    }
}
