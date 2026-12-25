<?php

declare(strict_types=1);

namespace App\Accounts\Tests;

use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\AddRestrictedFundInteractor;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\CashHoldings;
use App\Accounts\UseCases\ConfirmHandoverInteractor;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\GetBooksChoicesInteractor;
use App\Accounts\UseCases\PlatformBackfill;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\RecordProviderPayoutInteractor;
use App\Accounts\UseCases\Requests\HandoverRequest;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Requests\ProviderPayoutRequest;
use App\Accounts\UseCases\Requests\RestrictedFundRequest;
use App\Accounts\UseCases\Requests\ReverseEntryRequest;
use App\Accounts\UseCases\ReverseJournalEntryInteractor;
use App\Accounts\UseCases\StartHandoverInteractor;
use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\Models\TicketType;
use App\Events\Entities\OrderStatus;
use App\Events\UseCases\ConfirmTicketPaymentInteractor;
use App\Events\UseCases\RecordEventExpenseInteractor;
use App\Events\UseCases\RecordRefundInteractor;
use App\Events\UseCases\RecordTicketSaleInteractor;
use App\Events\UseCases\Requests\EventExpenseRequest;
use App\Events\UseCases\Requests\RecordRefundRequest;
use App\Events\UseCases\Requests\RecordTicketSaleRequest;
use App\Events\UseCases\Requests\StartTicketOrderRequest;
use App\Events\UseCases\Requests\VerifyExpenseRequest;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\Events\UseCases\Requests\VoidTicketSaleRequest;
use App\Events\UseCases\StartTicketOrderInteractor;
use App\Events\UseCases\VerifyEventExpenseInteractor;
use App\Events\UseCases\VoidEventExpenseInteractor;
use App\Events\UseCases\VoidTicketSaleInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\Testing\TestCase;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use App\Foundation\UseCases\Payments\PaymentOutcome;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\RecordContributionInteractor;
use App\Fundraising\UseCases\Requests\RecordContributionRequest;
use App\Fundraising\UseCases\Requests\VoidContributionRequest;
use App\Fundraising\UseCases\VoidContributionInteractor;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use App\Membership\Entities\Models\MembershipPayment;
use App\Membership\Entities\PaymentChannel;
use App\Membership\UseCases\RecordMembershipPaymentInteractor;
use App\Membership\UseCases\Requests\RecordMembershipPaymentRequest;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** Phase 2: money recorded elsewhere in the platform reaches the books, once, in the right account and fund. */
final class PlatformMoneyTest extends TestCase
{
    private User $treasurer;

    private User $seller;

    private Event $event;

    private TicketType $couple;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2025-03-20 10:00');
        $this->treasurer = User::factory()->create(['name' => 'Tharindu Perera']);
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->seller = User::factory()->create(['name' => 'Nimal Silva']);
        $this->seller->assignRole(Role::EventAdmin->value);

        $this->event = Event::plan('WAYO with Sena', CarbonImmutable::parse('2025-03-29 18:00'), null, null, null, 2, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();
        $this->event->admins()->attach($this->seller->id);
        $this->couple = TicketType::define($this->event, 'Couple', Money::fromRupees(5000), 1, null, false);
        $this->couple->save();
    }

    private function open(string $on = '2025-01-01'): void
    {
        app(RecordOpeningPositionInteractor::class)->execute($this->treasurer, OpeningPositionRequest::validateAndCreate([
            'opens_on' => $on,
            'balances' => [['account_id' => LedgerAccount::byCode('bank')->id, 'amount' => '100,000']],
        ]));
    }

    private function balance(string $code): int
    {
        return app(Books::class)->balance(LedgerAccount::byCode($code));
    }

    private function fee(string $channel, ?string $account = null, string $on = '2025-03-05'): Member
    {
        $member = Member::factory()->approved()->numbered('M-120')->create(['full_name' => 'Kasun Perera']);

        return app(RecordMembershipPaymentInteractor::class)->execute($this->treasurer, $member->id, RecordMembershipPaymentRequest::validateAndCreate([
            'amount' => 2500, 'channel' => $channel, 'received_on' => $on, 'money_account_id' => $account,
        ]));
    }

    private function sell(User $by, string $method = 'cash', ?string $account = null, int $quantity = 1): TicketSale
    {
        return app(RecordTicketSaleInteractor::class)->execute($by, $this->event->id, RecordTicketSaleRequest::validateAndCreate([
            'buyer_name' => 'Ruwan Dias', 'buyer_phone' => '0771234567', 'payment_method' => $method, 'money_account_id' => $account,
            'lines' => [['ticket_type_id' => $this->couple->id, 'quantity' => $quantity]],
        ]));
    }

    #[Test]
    public function when_the_books_are_not_open_then_money_recorded_elsewhere_posts_nothing(): void
    {
        $this->fee('cash');
        $this->sell($this->seller);

        $this->assertSame(0, JournalEntry::query()->count());
        $this->assertNull(app(GetBooksChoicesInteractor::class)->execute($this->treasurer));
    }

    #[Test]
    public function when_a_fee_is_recorded_then_it_goes_to_the_account_its_channel_suggests(): void
    {
        $this->open();

        $this->fee('cash');

        $entry = JournalEntry::query()->where('kind', 'receipt')->sole();
        $this->assertSame('R2025-0001', $entry->number);
        $this->assertSame('Kasun Perera (M-120)', $entry->counterparty);
        $this->assertSame(250_000, $this->balance('cash-treasurer'));
        $this->assertSame(-250_000, $this->balance('membership-fees'));
        $this->assertSame(10_000_000 + 250_000, app(Books::class)->fundBalance(Fund::general()));
    }

    #[Test]
    public function when_a_fee_is_paid_by_transfer_then_it_goes_to_the_bank(): void
    {
        $this->open();

        $this->fee('bank_transfer');

        $this->assertSame(10_250_000, $this->balance('bank'));
    }

    #[Test]
    public function when_a_fee_was_received_before_the_books_opened_then_it_is_left_to_the_opening_balances(): void
    {
        $this->open('2025-03-01');

        $this->fee('cash', on: '2025-02-20');

        $this->assertSame(1, JournalEntry::query()->count());
    }

    #[Test]
    public function when_a_fees_entry_is_reversed_in_the_books_then_it_is_refused(): void
    {
        $this->open();
        $this->fee('cash');
        $entry = JournalEntry::query()->where('kind', 'receipt')->sole();

        $this->expectExceptionObject(AccountsException::feeCannotBeUndone());
        app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $entry->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Wrong']));
    }

    #[Test]
    public function when_an_event_admin_takes_cash_then_it_is_in_their_own_cash_account_made_on_the_spot(): void
    {
        $this->open();

        $this->sell($this->seller);

        $own = LedgerAccount::query()->where('holder_id', $this->seller->id)->sole();
        $this->assertSame('Cash – Nimal Silva', $own->name);
        $this->assertSame(500_000, app(Books::class)->balance($own));
        $this->assertSame(500_000, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
    }

    #[Test]
    public function when_an_event_admin_chooses_the_treasurers_cash_then_it_is_refused_and_nothing_is_sold(): void
    {
        $this->open();

        try {
            $this->sell($this->seller, account: LedgerAccount::byCode('cash-treasurer')->id);
            $this->fail('The seller put money in the treasurer\'s cash.');
        } catch (AccountsException $e) {
            $this->assertSame(['money_account_id' => AccountsException::accountNotYours('money_account_id')->getMessage()], $e->errors());
        }

        $this->assertSame(0, TicketSale::query()->count());
    }

    #[Test]
    public function when_a_sale_is_voided_then_its_entry_is_reversed_and_cannot_be_reversed_from_the_books(): void
    {
        $this->open();
        $sale = $this->sell($this->treasurer);
        $entry = JournalEntry::query()->where('kind', 'receipt')->sole();

        try {
            app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $entry->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Wrong']));
            $this->fail('A sale\'s entry was reversed from the books.');
        } catch (AccountsException $e) {
            $this->assertStringContainsString('ticket sales', $e->getMessage());
        }

        app(VoidTicketSaleInteractor::class)->execute($this->treasurer, $sale->id, VoidTicketSaleRequest::validateAndCreate(['reason' => 'Entered twice']));

        $this->assertTrue($entry->fresh()->isReversed());
        $this->assertSame(0, $this->balance('cash-treasurer'));
    }

    #[Test]
    public function when_a_contribution_is_recorded_then_it_lands_in_its_events_fund_or_the_one_chosen_and_voiding_reverses_it(): void
    {
        $this->open();
        $fundraising = FundraisingEvent::called('WAYO with Sena');
        $this->event->forceFill(['fundraising_event_id' => $fundraising->id])->save();
        $building = app(AddRestrictedFundInteractor::class)->execute($this->treasurer, RestrictedFundRequest::validateAndCreate(['name' => 'School building']));
        $supporter = Supporter::factory()->create(['name' => 'Lanka Hardware']);
        $record = fn (?string $fund) => app(RecordContributionInteractor::class)->execute($this->treasurer, $supporter->id, RecordContributionRequest::validateAndCreate([
            'type' => 'sponsorship', 'amount' => '50,000', 'received_on' => '2025-03-10', 'event_id' => $fundraising->id, 'fund_id' => $fund,
        ]));

        $sponsorship = $record(null);
        $record($building->id);

        $this->assertSame(5_000_000, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
        $this->assertSame(5_000_000, app(Books::class)->fundBalance($building));
        $this->assertSame(10_000_000 + 10_000_000, $this->balance('bank'));

        app(VoidContributionInteractor::class)->execute($this->treasurer, $sponsorship->id, VoidContributionRequest::validateAndCreate(['reason' => 'Cheque bounced']));
        $this->assertSame(0, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
    }

    #[Test]
    public function when_an_online_payment_is_paid_out_then_the_bank_gets_it_less_the_fee_and_the_provider_clears(): void
    {
        $this->open();
        $gateway = app(PaymentGateway::class);
        $redirect = app(StartTicketOrderInteractor::class)->execute(null, $this->event->id, StartTicketOrderRequest::from([
            'buyer_name' => 'Ruwan Dias', 'buyer_email' => 'ruwan@example.test', 'lines' => [['ticket_type_id' => $this->couple->id, 'quantity' => 2]],
        ]));
        app(ConfirmTicketPaymentInteractor::class)->execute($gateway->complete($redirect->reference, PaymentOutcome::Paid));
        $this->assertSame(1_000_000, $this->balance('provider'));

        app(RecordProviderPayoutInteractor::class)->execute($this->treasurer, ProviderPayoutRequest::validateAndCreate([
            'entered_on' => '2025-03-20', 'bank_account_id' => LedgerAccount::byCode('bank')->id, 'amount' => '10,000', 'fee' => '300', 'event_id' => $this->event->id,
        ]));

        $this->assertSame(0, $this->balance('provider'));
        $this->assertSame(10_000_000 + 970_000, $this->balance('bank'));
        $this->assertSame(1_000_000 - 30_000, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
    }

    #[Test]
    public function when_a_late_payment_is_refunded_then_the_money_held_for_the_buyer_goes_back(): void
    {
        $this->open();
        $gateway = app(PaymentGateway::class);
        $redirect = app(StartTicketOrderInteractor::class)->execute(null, $this->event->id, StartTicketOrderRequest::from([
            'buyer_name' => 'Ruwan Dias', 'buyer_email' => 'ruwan@example.test', 'lines' => [['ticket_type_id' => $this->couple->id, 'quantity' => 2]],
        ]));
        $callback = $gateway->complete($redirect->reference, PaymentOutcome::Paid);
        CarbonImmutable::setTestNow('2025-03-20 10:30');
        $this->sell($this->treasurer, quantity: 2);

        $order = app(ConfirmTicketPaymentInteractor::class)->execute($callback);
        $this->assertSame(OrderStatus::NeedsRefund, $order->status);
        $this->assertSame(1_000_000, $this->balance('provider'));
        $this->assertSame(-1_000_000, $this->balance('held-for-others'));

        app(RecordRefundInteractor::class)->execute($this->treasurer, $order->id, RecordRefundRequest::validateAndCreate(['reference' => 'REF-1']));

        $this->assertSame(0, $this->balance('provider'));
        $this->assertSame(0, $this->balance('held-for-others'));
    }

    #[Test]
    public function when_an_expense_is_verified_then_it_is_paid_from_the_account_chosen_and_voiding_reverses_it(): void
    {
        $this->open();
        $expense = app(RecordEventExpenseInteractor::class)->execute($this->seller, $this->event->id, EventExpenseRequest::validateAndCreate([
            'amount' => '28,000', 'category' => 'printing', 'payee' => 'Kasun Printers', 'spent_on' => '2025-03-10',
        ]));
        $this->assertSame(1, JournalEntry::query()->count());

        app(VerifyEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, $expense->id, new VerifyExpenseRequest);

        $this->assertSame(10_000_000 - 2_800_000, $this->balance('bank'));
        $this->assertSame(2_800_000, $this->balance('printing'));

        app(VoidEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, $expense->id, VoidExpenseRequest::validateAndCreate(['reason' => 'Paid twice']));
        $this->assertSame(10_000_000, $this->balance('bank'));
    }

    #[Test]
    public function when_an_expense_would_take_a_float_below_zero_then_verifying_is_refused_and_it_stays_unverified(): void
    {
        $this->open();
        $this->sell($this->seller);
        $float = LedgerAccount::query()->where('holder_id', $this->seller->id)->sole();
        $expense = app(RecordEventExpenseInteractor::class)->execute($this->seller, $this->event->id, EventExpenseRequest::validateAndCreate([
            'amount' => '8,000', 'category' => 'food', 'payee' => 'Bakery', 'spent_on' => '2025-03-20',
        ]));

        try {
            app(VerifyEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, $expense->id, VerifyExpenseRequest::from(['paid_from_account_id' => $float->id]));
            $this->fail('The float went below zero.');
        } catch (AccountsException) {
        }

        $this->assertFalse(EventExpense::query()->findOrFail($expense->id)->isVerified());
    }

    #[Test]
    public function when_a_collector_hands_cash_to_the_treasurer_then_it_moves_only_once_confirmed(): void
    {
        $this->open();
        $this->sell($this->seller);
        $float = LedgerAccount::query()->where('holder_id', $this->seller->id)->sole();
        $hand = fn (string $amount) => app(StartHandoverInteractor::class)->execute($this->seller, HandoverRequest::validateAndCreate([
            'from_account_id' => $float->id, 'to_account_id' => LedgerAccount::byCode('cash-treasurer')->id, 'amount' => $amount, 'handed_on' => '2025-03-20',
        ]));

        $handover = $hand('5,000');
        $this->assertSame(500_000, app(Books::class)->balance($float));

        try {
            $hand('1');
            $this->fail('More was handed over than held.');
        } catch (AccountsException) {
        }
        try {
            app(ConfirmHandoverInteractor::class)->execute($this->seller, $handover->id);
            $this->fail('The collector confirmed their own handover.');
        } catch (AccountsException) {
        }

        app(ConfirmHandoverInteractor::class)->execute($this->treasurer, $handover->id);

        $this->assertSame(0, app(Books::class)->balance($float));
        $this->assertSame(500_000, $this->balance('cash-treasurer'));
        $this->assertNotNull(CashHandover::query()->findOrFail($handover->id)->journal_entry_id);
    }

    #[Test]
    public function when_a_collector_keeps_cash_more_than_14_days_then_the_treasurer_sees_it(): void
    {
        $this->open();
        CarbonImmutable::setTestNow('2025-03-01 10:00');
        $this->sell($this->seller);
        CarbonImmutable::setTestNow('2025-03-14 10:00');
        $this->assertSame([], app(CashHoldings::class)->overdue());

        CarbonImmutable::setTestNow('2025-03-20 10:00');
        $overdue = app(CashHoldings::class)->overdue();

        $this->assertSame('Cash – Nimal Silva', $overdue[0]['name']);
        $this->assertSame(500_000, $overdue[0]['held_too_long_cents']);
    }

    #[Test]
    public function when_records_made_before_this_phase_are_backfilled_then_they_go_to_be_placed_once(): void
    {
        $member = Member::factory()->approved()->create();
        $early = MembershipPayment::recordFor($member, Money::fromRupees(1000), PaymentChannel::Cash, CarbonImmutable::parse('2024-12-20'), null, null, $this->treasurer);
        $early->save();
        $late = MembershipPayment::recordFor($member, Money::fromRupees(2500), PaymentChannel::Cash, CarbonImmutable::parse('2025-02-10'), null, null, $this->treasurer);
        $late->save();
        $this->sell($this->seller);
        $this->open();

        $this->assertSame(['fees' => 1, 'contributions' => 0, 'ticket_sales' => 1, 'expenses' => 0], app(PlatformBackfill::class)->pending());
        $result = app(PlatformBackfill::class)->run(null);

        $this->assertSame(2, $result['posted']);
        $this->assertSame(750_000, $this->balance('to-be-placed'));
        $this->assertSame(0, app(PlatformBackfill::class)->run(null)['posted']);
    }
}
