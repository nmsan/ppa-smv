<?php

declare(strict_types=1);

namespace App\Events\Tests;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\TicketType;
use App\Events\Testing\FakeReceiptStore;
use App\Events\Testing\FakeTicketMailer;
use App\Events\UseCases\AddBudgetLineInteractor;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Events\UseCases\Contracts\TicketMailer;
use App\Events\UseCases\DeleteBudgetLineInteractor;
use App\Events\UseCases\DownloadExpenseReceiptInteractor;
use App\Events\UseCases\EventStatement;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\GetEventMoneyInteractor;
use App\Events\UseCases\GetEventOverviewInteractor;
use App\Events\UseCases\RecordEventExpenseInteractor;
use App\Events\UseCases\RecordTicketSaleInteractor;
use App\Events\UseCases\Requests\BudgetLineRequest;
use App\Events\UseCases\Requests\EventExpenseRequest;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\Events\UseCases\Requests\VerifyExpenseRequest;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\Events\UseCases\Requests\VoidTicketSaleRequest;
use App\Events\UseCases\VerifyEventExpenseInteractor;
use App\Events\UseCases\VoidEventExpenseInteractor;
use App\Events\UseCases\VoidTicketSaleInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

/** An event's budget, the money it spends, and the statement of the two against what came in. */
final class EventMoneyTest extends TestCase
{
    private Event $event;

    private TicketType $member;

    private User $treasurer;

    private User $admin;

    private FakeReceiptStore $receipts;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2027-01-10 10:00');
        $this->treasurer = User::factory()->create();
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::EventAdmin->value);

        $this->event = Event::plan('Dinner dance 2027', CarbonImmutable::parse('2027-03-15 19:00'), 'Waters Edge', null, null, null, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->event->admins()->attach($this->admin->id);
        $this->member = TicketType::define($this->event, 'Member', Money::fromRupees(7500), 1, null, false);
        $this->member->save();

        $this->receipts = new FakeReceiptStore;
        $this->app->instance(ReceiptStore::class, $this->receipts);
        $this->app->instance(TicketMailer::class, new FakeTicketMailer);
    }

    private function budget(string $kind, string $category, string $amount, ?User $by = null): void
    {
        app(AddBudgetLineInteractor::class)->execute($by ?? $this->treasurer, $this->event->id, BudgetLineRequest::validateAndCreate([
            'kind' => $kind, 'category' => $category, 'amount' => $amount,
        ]));
    }

    /** @param  array<string, mixed>  $fields */
    private function spend(string $amount, string $category = 'food', ?User $by = null, array $fields = []): EventExpense
    {
        return app(RecordEventExpenseInteractor::class)->execute($by ?? $this->admin, $this->event->id, EventExpenseRequest::validateAndCreate([
            'amount' => $amount,
            'category' => $category,
            'payee' => 'Waters Edge Hotel',
            'spent_on' => '2027-01-09',
            ...$fields,
        ]));
    }

    private function sell(int $quantity): string
    {
        return app(RecordTicketSaleInteractor::class)->execute($this->treasurer, $this->event->id, RecordTicketSaleRequest::from([
            'buyer_name' => 'Ruwan Dias',
            'buyer_phone' => '0771234567',
            'payment_method' => 'cash',
            'lines' => [['ticket_type_id' => $this->member->id, 'quantity' => $quantity]],
        ]))->id;
    }

    #[Test]
    public function when_the_statement_is_worked_out_then_budget_and_actual_are_side_by_side_with_the_result(): void
    {
        $this->budget('income', 'tickets', '1,500,000');
        $this->budget('expense', 'food', '600,000');
        $this->budget('expense', 'venue', '200,000');
        $this->sell(4);
        $this->spend('45,000');

        $s = app(EventStatement::class)->for($this->event);

        $this->assertSame(150_000_000, $s['income']['budget_cents']);
        $this->assertSame(3_000_000, $s['income']['actual_cents']);
        $this->assertSame(80_000_000, $s['expenses']['budget_cents']);
        $this->assertSame(4_500_000, $s['expenses']['actual_cents']);
        $this->assertSame(70_000_000, $s['result']['budget_cents']);
        $this->assertSame(-1_500_000, $s['result']['actual_cents']);
        $this->assertSame(['venue', 'food'], array_column($s['expenses']['rows'], 'category'));
    }

    #[Test]
    public function when_a_sale_is_voided_then_its_income_drops_out_of_the_statement(): void
    {
        $sale = $this->sell(2);
        $this->sell(1);

        app(VoidTicketSaleInteractor::class)->execute($this->treasurer, $sale, VoidTicketSaleRequest::from(['reason' => 'Refunded']));

        $this->assertSame(750_000, app(EventStatement::class)->for($this->event)['income']['actual_cents']);
    }

    #[Test]
    public function when_an_event_admin_records_an_expense_then_it_counts_and_waits_for_the_treasurer(): void
    {
        $expense = $this->spend('45,000');

        $this->assertFalse($expense->isVerified());
        $s = app(EventStatement::class)->for($this->event);
        $this->assertSame(4_500_000, $s['expenses']['actual_cents']);
        $this->assertSame(4_500_000, $s['expenses']['unverified_cents']);
        $needs = app(GetEventOverviewInteractor::class)->execute($this->treasurer, $this->event->id)['needs'];
        $this->assertContains('1 expense to verify', array_column($needs, 'title'));
    }

    #[Test]
    public function when_the_treasurer_records_an_expense_then_it_is_verified_already(): void
    {
        $this->assertTrue($this->spend('12,000', by: $this->treasurer)->isVerified());
    }

    #[Test]
    public function when_the_treasurer_verifies_an_expense_then_it_is_no_longer_waiting(): void
    {
        $expense = $this->spend('45,000');

        app(VerifyEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, $expense->id, new VerifyExpenseRequest);

        $expense->refresh();
        $this->assertTrue($expense->isVerified());
        $this->assertSame($this->treasurer->id, $expense->verified_by);
        $this->assertSame(0, app(EventStatement::class)->for($this->event)['expenses']['unverified_cents']);
    }

    #[Test]
    public function when_an_event_admin_tries_to_verify_then_it_is_refused(): void
    {
        $expense = $this->spend('45,000');

        $this->expectExceptionObject(EventsException::onlyTreasurerVerifies());
        app(VerifyEventExpenseInteractor::class)->execute($this->admin, $this->event->id, $expense->id, new VerifyExpenseRequest);
    }

    #[Test]
    public function when_an_expense_is_voided_then_it_stops_counting_but_is_kept_with_its_reason(): void
    {
        $expense = $this->spend('45,000');

        app(VoidEventExpenseInteractor::class)->execute($this->admin, $this->event->id, $expense->id, VoidExpenseRequest::from(['reason' => 'Entered twice']));

        $this->assertSame(0, app(EventStatement::class)->for($this->event)['expenses']['actual_cents']);
        $row = app(GetEventMoneyInteractor::class)->execute($this->treasurer, $this->event->id)['expenses'][0];
        $this->assertTrue($row['voided']);
        $this->assertSame('Entered twice', $row['void_reason']);
    }

    #[Test]
    public function when_an_event_admin_voids_a_verified_expense_then_it_is_refused(): void
    {
        $expense = $this->spend('45,000');
        app(VerifyEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, $expense->id, new VerifyExpenseRequest);

        $this->expectExceptionObject(EventsException::onlyTreasurerVoidsVerified());
        app(VoidEventExpenseInteractor::class)->execute($this->admin, $this->event->id, $expense->id, VoidExpenseRequest::from(['reason' => 'Wrong']));
    }

    #[Test]
    public function when_a_saved_expense_is_changed_then_it_is_refused(): void
    {
        $expense = $this->spend('45,000');
        $expense->amount_cents = 100;

        $this->expectExceptionObject(EventsException::expenseIsFixed());
        $expense->save();
    }

    #[Test]
    public function when_a_saved_expense_is_deleted_then_it_is_refused(): void
    {
        $expense = $this->spend('45,000');

        $this->expectExceptionObject(EventsException::expenseIsFixed());
        $expense->delete();
    }

    #[Test]
    public function when_the_event_is_over_then_bills_can_still_be_entered_but_the_budget_is_fixed(): void
    {
        $this->event->status = EventStatus::Held;
        $this->event->save();

        $this->spend('8,000', 'transport');
        $this->assertSame(800_000, app(EventStatement::class)->for($this->event)['expenses']['actual_cents']);

        $this->expectExceptionObject(EventsException::eventIsOver('held'));
        $this->budget('expense', 'food', '10,000');
    }

    #[Test]
    public function when_an_admin_of_another_event_records_an_expense_then_it_is_refused(): void
    {
        $stranger = User::factory()->create();
        $stranger->assignRole(Role::EventAdmin->value);

        $this->expectExceptionObject(EventsException::notYourEvent());
        $this->spend('1,000', by: $stranger);
    }

    #[Test]
    public function when_a_receipt_is_attached_then_those_who_manage_the_event_can_download_it(): void
    {
        $expense = $this->spend('45,000', fields: ['receipt' => UploadedFile::fake()->createWithContent('bill.pdf', '%PDF-1.4 bill')]);

        $file = app(DownloadExpenseReceiptInteractor::class)->execute($this->treasurer, $this->event->id, $expense->id);

        $this->assertSame('%PDF-1.4 bill', $file->contents);
        $this->assertSame('application/pdf', $file->mimeType);
    }

    #[Test]
    public function when_a_budget_category_does_not_match_its_side_then_it_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->budget('income', 'food', '10,000');
    }

    #[Test]
    public function when_a_budget_line_is_deleted_then_it_leaves_the_statement(): void
    {
        $this->budget('expense', 'food', '600,000');
        $line = app(GetEventMoneyInteractor::class)->execute($this->treasurer, $this->event->id)['budget'][0];

        app(DeleteBudgetLineInteractor::class)->execute($this->admin, $this->event->id, $line['id']);

        $this->assertSame([], app(EventStatement::class)->for($this->event)['expenses']['rows']);
    }
}
