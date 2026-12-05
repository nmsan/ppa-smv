<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventCommitteeMember;
use App\Events\Entities\Models\EventNotice;
use App\Events\Entities\Models\EventTask;
use App\Events\Entities\Models\TicketType;
use App\Events\Testing\FakeEventNotifier;
use App\Events\Testing\FakeReceiptStore;
use App\Events\Testing\FakeTicketMailer;
use App\Events\UseCases\AnnounceEventInteractor;
use App\Events\UseCases\Contracts\EventNotifier;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\GetEventNoticesInteractor;
use App\Events\UseCases\RecordEventExpenseInteractor;
use App\Events\UseCases\RecordTicketSaleInteractor;
use App\Events\UseCases\Requests\AnnounceEventRequest;
use App\Events\UseCases\Requests\EventExpenseRequest;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\Events\UseCases\SendDueTaskNoticesInteractor;
use App\Events\UseCases\SendEventRemindersInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

/** What the app tells people about an event: announcements, reminders, expenses to verify, overdue tasks. */
final class EventNoticesTest extends TestCase
{
    private Event $event;

    private TicketType $member;

    private User $treasurer;

    private User $admin;

    private FakeEventNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-03-01 10:00');
        $this->treasurer = User::factory()->create(['name' => 'Nimal Treasurer', 'email' => 'treasurer@ppa.test']);
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->admin = User::factory()->create(['name' => 'Sunil Admin', 'email' => 'sunil@ppa.test']);
        $this->admin->assignRole(Role::EventAdmin->value);

        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->event->admins()->attach($this->admin->id);
        $this->member = TicketType::define($this->event, 'Member', Money::fromRupees(7500), 1, null, false);
        $this->member->save();

        $this->notifier = new FakeEventNotifier;
        $this->app->instance(EventNotifier::class, $this->notifier);
        $this->app->instance(TicketMailer::class, new FakeTicketMailer);
        $this->app->instance(ReceiptStore::class, new FakeReceiptStore);
    }

    private function sell(string $buyer, ?string $email): void
    {
        app(RecordTicketSaleInteractor::class)->execute($this->treasurer, $this->event->id, RecordTicketSaleRequest::from([
            'buyer_name' => $buyer,
            'buyer_phone' => '0771234567',
            'buyer_email' => $email,
            'payment_method' => 'cash',
            'lines' => [['ticket_type_id' => $this->member->id, 'quantity' => 1]],
        ]));
    }

    /** @param  array<string, mixed>  $fields */
    private function announce(User $by, array $fields): int
    {
        return app(AnnounceEventInteractor::class)->execute($by, $this->event->id, AnnounceEventRequest::validateAndCreate([
            'audience' => 'all', 'confirmed' => true, ...$fields,
        ]));
    }

    private function members(): void
    {
        Member::factory()->create(['full_name' => 'Kamal Silva', 'email' => 'kamal@example.test', 'ol_year' => 2002, 'al_year' => 2005]);
        Member::factory()->create(['full_name' => 'Ayesha Fernando', 'email' => 'AYESHA@example.test', 'ol_year' => 2002, 'al_year' => 2005]);
        Member::factory()->create(['full_name' => 'Ruwan Dias', 'email' => 'ruwan@example.test', 'ol_year' => 2007, 'al_year' => 2010]);
        Member::factory()->create(['full_name' => 'No Email', 'email' => null, 'ol_year' => 2002, 'al_year' => 2005]);
        Member::factory()->create(['full_name' => 'Lapsed Member', 'email' => 'lapsed@example.test', 'status' => MembershipStatus::Lapsed, 'ol_year' => 2002, 'al_year' => 2005]);
    }

    #[Test]
    public function when_an_event_admin_enters_an_expense_then_the_treasurer_is_asked_to_verify_it(): void
    {
        app(RecordEventExpenseInteractor::class)->execute($this->admin, $this->event->id, EventExpenseRequest::validateAndCreate([
            'amount' => '12,500', 'category' => 'decorations', 'payee' => 'Flower Shop', 'spent_on' => '2027-02-28', 'description' => 'Table flowers',
        ]));

        $this->assertSame(['treasurer@ppa.test'], $this->notifier->recipients());
        $this->assertSame('Expense to verify: Dinner dance 2027', $this->notifier->sent[0]->subject);
        $this->assertStringContainsString('Rs. 12,500.00', implode(' ', $this->notifier->sent[0]->paragraphs));
    }

    #[Test]
    public function when_the_treasurer_enters_an_expense_then_nobody_is_asked_to_verify_it(): void
    {
        app(RecordEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, EventExpenseRequest::validateAndCreate([
            'amount' => '12,500', 'category' => 'decorations', 'payee' => 'Flower Shop', 'spent_on' => '2027-02-28', 'description' => 'Table flowers',
        ]));

        $this->assertSame([], $this->notifier->sent);
    }

    #[Test]
    public function when_a_task_is_overdue_then_the_event_admins_hear_too(): void
    {
        $kamal = Member::factory()->create(['full_name' => 'Kamal Silva', 'email' => 'kamal@example.test']);
        $place = EventCommitteeMember::query()->create(['event_id' => $this->event->id, 'member_id' => $kamal->id]);
        EventTask::query()->create(['event_id' => $this->event->id, 'title' => 'Book the band', 'assignee_id' => $place->id, 'due_on' => '2027-02-20', 'priority' => 'normal', 'status' => 'to_do']);

        app(SendDueTaskNoticesInteractor::class)->execute();
        app(SendDueTaskNoticesInteractor::class)->execute();

        $this->assertSame(['kamal@example.test', 'sunil@ppa.test'], $this->notifier->recipients());
        $this->assertStringContainsString('It is with Kamal Silva.', implode(' ', $this->notifier->sent[1]->paragraphs));
    }

    #[Test]
    public function when_an_event_is_announced_then_each_current_member_with_an_email_is_told_once(): void
    {
        $this->members();

        $this->assertSame(2, $this->announce($this->admin, ['audience' => 'batch', 'batch_key' => 2005, 'message' => 'Bring your batch!']));
        $this->assertSame(1, $this->announce($this->admin, []));
        $this->assertSame(0, $this->announce($this->admin, []));

        $this->assertEqualsCanonicalizing(['kamal@example.test', 'ayesha@example.test', 'ruwan@example.test'], $this->notifier->recipients());
        $this->assertSame('Tickets on sale: Dinner dance 2027', $this->notifier->sent[0]->subject);
        $this->assertContains('Bring your batch!', $this->notifier->sent[0]->paragraphs);
    }

    #[Test]
    public function when_the_notices_page_opens_then_it_shows_how_many_an_announcement_would_reach(): void
    {
        $this->members();
        $this->announce($this->admin, ['audience' => 'batch', 'batch_key' => 2010]);

        $page = app(GetEventNoticesInteractor::class)->execute($this->admin, $this->event->id);

        $this->assertSame(2, $page['announce']['all']);
        $this->assertSame([['key' => 2005, 'members' => 2]], $page['announce']['batches']);
        $this->assertSame(1, $page['announce']['already']);
        $this->assertSame('Tickets on sale: announced to the 2010 batch', $page['notices'][0]['title']);
        $this->assertSame(1, $page['notices'][0]['sent']);
    }

    #[Test]
    public function when_an_announcement_is_not_confirmed_then_nothing_is_sent(): void
    {
        $this->members();

        try {
            $this->announce($this->admin, ['confirmed' => false]);
            $this->fail('An unconfirmed announcement went out.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('confirmed', $e->errors());
        }
        $this->assertSame([], $this->notifier->sent);
    }

    #[Test]
    public function when_sales_are_not_open_then_the_event_cannot_be_announced(): void
    {
        $this->members();
        $this->event->status = EventStatus::Draft;
        $this->event->save();

        $this->expectException(EventsException::class);
        $this->announce($this->treasurer, []);
    }

    #[Test]
    public function when_a_batch_has_nobody_with_an_email_then_the_announcement_is_refused(): void
    {
        $this->members();

        try {
            $this->announce($this->treasurer, ['audience' => 'batch', 'batch_key' => 1999]);
            $this->fail('An empty batch was announced to.');
        } catch (EventsException $e) {
            $this->assertSame('No member of the 1999 batch has an email address.', $e->getMessage());
        }
    }

    #[Test]
    public function when_an_event_is_two_days_away_then_ticket_holders_are_reminded_once(): void
    {
        $this->sell('Ruwan Dias', 'ruwan@example.test');
        $this->sell('Ruwan Dias', 'RUWAN@example.test');
        $this->sell('Walk In', null);

        CarbonImmutable::setTestNow('2027-03-13 07:00');
        $sent = app(SendEventRemindersInteractor::class)->execute();
        app(SendEventRemindersInteractor::class)->execute();

        $this->assertSame(['two_days' => 1, 'today' => 0], $sent);
        $this->assertSame(['ruwan@example.test'], $this->notifier->recipients());
        $this->assertSame('Reminder: Dinner dance 2027 on Monday 15 March', $this->notifier->sent[0]->subject);
        $this->assertSame('No email address', EventNotice::query()->where('recipient_name', 'Walk In')->value('failed_reason'));
    }

    #[Test]
    public function when_it_is_the_morning_of_the_event_then_ticket_holders_are_reminded_again(): void
    {
        $this->sell('Ruwan Dias', 'ruwan@example.test');

        CarbonImmutable::setTestNow('2027-03-13 07:00');
        app(SendEventRemindersInteractor::class)->execute();
        CarbonImmutable::setTestNow('2027-03-15 07:00');
        app(SendEventRemindersInteractor::class)->execute();

        $this->assertSame(['Reminder: Dinner dance 2027 on Monday 15 March', 'Today: Dinner dance 2027'],
            array_map(fn ($n) => $n->subject, $this->notifier->sent));
    }

    #[Test]
    public function when_an_event_is_cancelled_or_still_a_draft_then_no_reminders_go_out(): void
    {
        $this->sell('Ruwan Dias', 'ruwan@example.test');
        $this->event->status = EventStatus::Cancelled;
        $this->event->save();

        CarbonImmutable::setTestNow('2027-03-13 07:00');
        app(SendEventRemindersInteractor::class)->execute();

        $this->assertSame([], $this->notifier->sent);
    }

    #[Test]
    public function when_someone_who_does_not_manage_the_event_opens_its_notices_then_they_are_refused(): void
    {
        $other = User::factory()->create();
        $other->assignRole(Role::EventAdmin->value);

        $this->expectException(EventsException::class);
        app(GetEventNoticesInteractor::class)->execute($other, $this->event->id);
    }
}
