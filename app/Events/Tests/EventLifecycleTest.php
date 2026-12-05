<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventCategory;
use App\Events\Entities\EventStatus;
use App\Events\Entities\EventVisibility;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventNotice;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Testing\FakeEventNotifier;
use App\Events\Testing\FakeTicketMailer;
use App\Events\UseCases\CancelEventInteractor;
use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\DuplicateEventInteractor;
use App\Events\UseCases\EventNotices;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\GetTicketShopInteractor;
use App\Events\UseCases\ListTicketedEventsInteractor;
use App\Events\UseCases\MarkEventHeldInteractor;
use App\Events\UseCases\RecordTicketSaleInteractor;
use App\Events\UseCases\Requests\CancelEventRequest;
use App\Events\UseCases\Requests\EventDetailsRequest;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\Events\UseCases\UpdateEventInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** An event's life after its tickets: cancelled with a reason, held, moved, copied, and who it is for. */
final class EventLifecycleTest extends TestCase
{
    private Event $event;

    private TicketType $member;

    private User $treasurer;

    private User $admin;

    private FakeEventNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->admin = User::factory()->create(['email' => 'nimal@ppa.test']);
        $this->admin->assignRole(Role::EventAdmin->value);

        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->save();
        $this->event->admins()->attach($this->admin->id);
        $this->member = TicketType::define($this->event, 'Member', Money::fromRupees(7500), 1, null, false);
        $this->member->save();

        $this->notifier = new FakeEventNotifier;
        $this->app->instance(EventNotifier::class, $this->notifier);
        $this->app->instance(TicketMailer::class, new FakeTicketMailer);
    }

    private function onSale(): void
    {
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
    }

    private function sell(string $buyer, ?string $email, string $phone = '0771234567'): TicketSale
    {
        return app(RecordTicketSaleInteractor::class)->execute($this->treasurer, $this->event->id, RecordTicketSaleRequest::from([
            'buyer_name' => $buyer,
            'buyer_phone' => $phone,
            'buyer_email' => $email,
            'payment_method' => 'cash',
            'lines' => [['ticket_type_id' => $this->member->id, 'quantity' => 1]],
        ]));
    }

    private function cancel(User $by, string $reason = 'The hotel closed for repairs'): void
    {
        app(CancelEventInteractor::class)->execute($by, $this->event->id, CancelEventRequest::from(['reason' => $reason]));
    }

    #[Test]
    public function when_an_event_has_no_venue_then_sales_cannot_open(): void
    {
        $this->event->venue = null;

        $this->expectExceptionObject(EventsException::needsVenueToOpen());
        $this->event->openSales(CarbonImmutable::now());
    }

    #[Test]
    public function when_the_event_has_already_started_then_sales_cannot_open(): void
    {
        $this->expectExceptionObject(EventsException::startedAlready());
        $this->event->openSales(CarbonImmutable::parse('2027-03-15 20:00'));
    }

    #[Test]
    public function when_the_treasurer_cancels_then_the_reason_who_and_when_are_kept(): void
    {
        $this->onSale();
        $this->cancel($this->treasurer, '  The hotel closed for repairs ');

        $event = $this->event->fresh();
        $this->assertSame(EventStatus::Cancelled, $event->status);
        $this->assertSame('The hotel closed for repairs', $event->cancel_reason);
        $this->assertSame($this->treasurer->id, $event->cancelled_by);
        $this->assertSame('2027-01-10 10:00', $event->cancelled_at->format('Y-m-d H:i'));
    }

    #[Test]
    public function when_an_event_admin_cancels_then_it_is_refused(): void
    {
        $this->expectExceptionObject(EventsException::onlyTreasurerCancels());
        $this->cancel($this->admin);
    }

    #[Test]
    public function when_a_cancellation_has_no_reason_then_it_is_refused(): void
    {
        $this->expectExceptionObject(EventsException::cancelNeedsReason());
        $this->event->cancel('   ', $this->treasurer, CarbonImmutable::now());
    }

    #[Test]
    public function when_an_event_is_cancelled_then_its_details_no_longer_change(): void
    {
        $this->cancel($this->treasurer);

        $this->expectExceptionObject(EventsException::eventIsOver('Cancelled'));
        app(UpdateEventInteractor::class)->execute($this->treasurer, $this->event->id, EventDetailsRequest::from([
            'name' => 'Dinner dance 2027', 'starts_at' => '2027-03-22 19:00', 'venue' => 'Waters Edge',
        ]));
    }

    #[Test]
    public function when_an_event_is_cancelled_then_the_gate_refuses_everyone(): void
    {
        $this->onSale();
        $this->cancel($this->treasurer);

        $this->assertFalse($this->event->fresh()->gateIsOpen(CarbonImmutable::parse('2027-03-15 19:30')));
        $this->expectExceptionObject(EventsException::eventCancelled());
        $this->event->fresh()->ensureGateOpen(CarbonImmutable::parse('2027-03-15 19:30'));
    }

    #[Test]
    public function when_an_event_is_cancelled_then_each_ticket_holder_and_admin_is_told_once(): void
    {
        $this->onSale();
        $this->sell('Ruwan Dias', 'ruwan@example.test');
        $this->sell('Ruwan Dias', 'RUWAN@example.test ');
        $this->sell('Kamala Perera', 'kamala@example.test');
        $voided = $this->sell('Sunil Fernando', 'sunil@example.test');
        $voided->void('Paid twice', $this->treasurer);
        $voided->save();

        $this->cancel($this->treasurer);
        app(EventNotices::class)->eventCancelled($this->event->fresh());

        $this->assertSame(['ruwan@example.test', 'kamala@example.test', 'nimal@ppa.test'], $this->notifier->recipients());
        $this->assertSame('Cancelled: Dinner dance 2027', $this->notifier->sent[0]->subject);
        $this->assertContains('Reason: The hotel closed for repairs', $this->notifier->sent[0]->paragraphs);
    }

    #[Test]
    public function when_a_buyer_has_no_email_or_it_fails_then_the_notice_log_says_so(): void
    {
        $this->onSale();
        $this->sell('Kamala Perera', 'kamala@example.test');
        $this->sell('Ruwan Dias', null, '0779876543');
        $this->notifier->failingFor = ['kamala@example.test'];

        $this->cancel($this->treasurer);

        $kamala = EventNotice::query()->where('recipient_name', 'Kamala Perera')->sole();
        $this->assertNull($kamala->sent_at);
        $this->assertSame('Mailbox unavailable', $kamala->failed_reason);
        $ruwan = EventNotice::query()->where('recipient_name', 'Ruwan Dias')->sole();
        $this->assertSame('No email address', $ruwan->failed_reason);
        $this->assertSame('0779876543', $ruwan->recipient_phone);
        $this->assertNotNull(EventNotice::query()->where('recipient_email', 'nimal@ppa.test')->value('sent_at'));
    }

    #[Test]
    public function when_the_date_moves_after_sales_open_then_ticket_holders_are_told_the_new_and_old_date(): void
    {
        $this->onSale();
        $this->sell('Ruwan Dias', 'ruwan@example.test');

        app(UpdateEventInteractor::class)->execute($this->treasurer, $this->event->id, EventDetailsRequest::from([
            'name' => 'Dinner dance 2027', 'starts_at' => '2027-03-22 19:00', 'venue' => 'Waters Edge',
        ]));

        $this->assertSame(['ruwan@example.test', 'nimal@ppa.test'], $this->notifier->recipients());
        $this->assertSame('Changed: Dinner dance 2027', $this->notifier->sent[0]->subject);
        $this->assertContains('It is now on Monday 22 March 2027, 7:00 pm at Waters Edge. It was on Monday 15 March 2027, 7:00 pm at Waters Edge.', $this->notifier->sent[0]->paragraphs);
    }

    #[Test]
    public function when_a_draft_event_moves_or_only_its_name_changes_then_nobody_is_told(): void
    {
        app(UpdateEventInteractor::class)->execute($this->treasurer, $this->event->id, EventDetailsRequest::from([
            'name' => 'Dinner dance 2027', 'starts_at' => '2027-03-22 19:00', 'venue' => 'Waters Edge',
        ]));
        $this->onSale();
        app(UpdateEventInteractor::class)->execute($this->treasurer, $this->event->id, EventDetailsRequest::from([
            'name' => 'Grand dinner dance 2027', 'starts_at' => '2027-03-22 19:00', 'venue' => 'Waters Edge',
        ]));

        $this->assertSame([], $this->notifier->sent);
    }

    #[Test]
    public function when_an_event_has_not_started_then_it_cannot_be_marked_held(): void
    {
        $this->onSale();

        $this->expectExceptionObject(EventsException::notStartedYet());
        app(MarkEventHeldInteractor::class)->execute($this->admin, $this->event->id);
    }

    #[Test]
    public function when_an_event_that_sold_tickets_has_started_then_it_can_be_marked_held(): void
    {
        $this->onSale();
        CarbonImmutable::setTestNow('2027-03-16 09:00');

        app(MarkEventHeldInteractor::class)->execute($this->admin, $this->event->id);

        $this->assertSame(EventStatus::Held, $this->event->fresh()->status);
        $this->assertSame('2027-03-16 09:00', $this->event->fresh()->held_at->format('Y-m-d H:i'));
    }

    #[Test]
    public function when_a_draft_event_is_marked_held_then_it_is_refused(): void
    {
        CarbonImmutable::setTestNow('2027-03-16 09:00');

        $this->expectExceptionObject(EventsException::cannotMarkHeld('Draft'));
        $this->event->markHeld(CarbonImmutable::now());
    }

    #[Test]
    public function when_an_event_is_duplicated_then_the_copy_is_a_draft_with_its_types_and_admins_but_no_sales(): void
    {
        $this->event->classify(EventCategory::Reunion, EventVisibility::Members);
        $this->event->save();
        $this->onSale();
        $this->sell('Ruwan Dias', 'ruwan@example.test');

        $copy = app(DuplicateEventInteractor::class)->execute($this->treasurer, $this->event->id);

        $this->assertSame('Copy of Dinner dance 2027', $copy->name);
        $this->assertSame(EventStatus::Draft, $copy->status);
        $this->assertSame(EventCategory::Reunion, $copy->category);
        $this->assertSame(EventVisibility::Members, $copy->visibility);
        $this->assertSame(['Member'], $copy->ticketTypes()->pluck('name')->all());
        $this->assertSame([$this->admin->id], $copy->admins()->pluck('users.id')->all());
        $this->assertSame(0, $copy->sales()->count());
    }

    #[Test]
    public function when_an_event_admin_duplicates_an_event_then_it_is_refused(): void
    {
        $this->expectExceptionObject(EventsException::onlyTreasurer());
        app(DuplicateEventInteractor::class)->execute($this->admin, $this->event->id);
    }

    #[Test]
    public function when_an_event_is_for_members_then_it_is_left_off_the_public_list_and_its_page_needs_a_member(): void
    {
        $this->event->classify(EventCategory::Reunion, EventVisibility::Members);
        $this->onSale();

        $this->assertSame([], app(ListTicketedEventsInteractor::class)->execute());
        $this->expectExceptionObject(EventsException::membersEvent());
        app(GetTicketShopInteractor::class)->execute(null, $this->event->id);
    }
}
