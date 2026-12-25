<?php

declare(strict_types=1);

namespace App\Accounts\Tests;

use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Testing\FakeAccountsPdfRenderer;
use App\Accounts\UseCases\AddRestrictedFundInteractor;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\ExportReceiptPdfInteractor;
use App\Accounts\UseCases\GetCashBookInteractor;
use App\Accounts\UseCases\GetEventFundInteractor;
use App\Accounts\UseCases\GetTrialBalanceInteractor;
use App\Accounts\UseCases\RecordAdjustmentInteractor;
use App\Accounts\UseCases\RecordFundTransferInteractor;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\RecordPaymentInteractor;
use App\Accounts\UseCases\RecordReceiptInteractor;
use App\Accounts\UseCases\RecordTransferInteractor;
use App\Accounts\UseCases\Requests\AdjustmentRequest;
use App\Accounts\UseCases\Requests\FundTransferRequest;
use App\Accounts\UseCases\Requests\MonthRequest;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\Accounts\UseCases\Requests\ReceiptRequest;
use App\Accounts\UseCases\Requests\RestrictedFundRequest;
use App\Accounts\UseCases\Requests\ReverseEntryRequest;
use App\Accounts\UseCases\Requests\TransferRequest;
use App\Accounts\UseCases\ReverseJournalEntryInteractor;
use App\Accounts\UseCases\RupeesInWords;
use App\Accounts\UseCases\SignOffEntryInteractor;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventExpense;
use App\Events\Testing\FakeReceiptStore;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

/** The books: double entry underneath, the rules every posting must keep, and the pages that read them. */
final class LedgerTest extends TestCase
{
    private User $treasurer;

    private User $reviewer;

    private LedgerAccount $bank;

    private LedgerAccount $cash;

    private FakeAccountsPdfRenderer $pdfs;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2025-03-20 10:00');
        $this->treasurer = User::factory()->create(['name' => 'Tharindu Perera']);
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->reviewer = User::factory()->create(['name' => 'Saman Fernando']);
        $this->reviewer->assignRole(Role::FinanceReviewer->value);
        $this->bank = LedgerAccount::byCode('bank');
        $this->cash = LedgerAccount::byCode('cash-treasurer');

        $this->app->instance(ReceiptStore::class, new FakeReceiptStore);
        $this->pdfs = new FakeAccountsPdfRenderer;
        $this->app->instance(AccountsPdfRenderer::class, $this->pdfs);
    }

    private function open(string $bank = '295,195', string $cash = '0', string $on = '2025-01-01'): JournalEntry
    {
        return app(RecordOpeningPositionInteractor::class)->execute($this->treasurer, OpeningPositionRequest::validateAndCreate([
            'opens_on' => $on,
            'balances' => [['account_id' => $this->bank->id, 'amount' => $bank], ['account_id' => $this->cash->id, 'amount' => $cash]],
        ]));
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function receive(array $lines, ?LedgerAccount $into = null, string $on = '2025-03-03', string $from = 'A past pupil'): JournalEntry
    {
        return app(RecordReceiptInteractor::class)->execute($this->treasurer, ReceiptRequest::validateAndCreate([
            'entered_on' => $on,
            'money_account_id' => ($into ?? $this->bank)->id,
            'counterparty' => $from,
            'description' => 'Received',
            'lines' => $lines,
        ]));
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function pay(array $lines, ?LedgerAccount $from = null, string $on = '2025-03-04', array $fields = []): JournalEntry
    {
        return app(RecordPaymentInteractor::class)->execute($this->treasurer, PaymentRequest::validateAndCreate([
            'entered_on' => $on,
            'money_account_id' => ($from ?? $this->bank)->id,
            'counterparty' => 'Kasun Printers',
            'description' => 'Paid',
            'lines' => $lines,
            'no_evidence_reason' => 'Bill to follow',
            ...$fields,
        ]));
    }

    private function account(string $code): string
    {
        return LedgerAccount::byCode($code)->id;
    }

    private function balance(LedgerAccount $account): int
    {
        return app(Books::class)->balance($account);
    }

    #[Test]
    public function when_nothing_is_opened_then_no_entry_can_be_made(): void
    {
        $this->expectExceptionObject(AccountsException::needsOpening());

        $this->receive([['account_id' => $this->account('donations'), 'amount' => '1,000']]);
    }

    #[Test]
    public function when_the_opening_position_is_recorded_then_what_is_left_is_the_general_fund_and_the_books_balance(): void
    {
        $fund = app(AddRestrictedFundInteractor::class)->execute($this->treasurer, RestrictedFundRequest::validateAndCreate(['name' => 'School building']));
        $opening = app(RecordOpeningPositionInteractor::class)->execute($this->treasurer, OpeningPositionRequest::validateAndCreate([
            'opens_on' => '2025-01-01',
            'balances' => [
                ['account_id' => $this->bank->id, 'amount' => '295,195'],
                ['account_id' => $this->account('loans-received'), 'amount' => '72,500'],
            ],
            'funds' => [['fund_id' => $fund->id, 'amount' => '100,000']],
        ]));

        $this->assertSame('J2025-0001', $opening->number);
        $this->assertSame(0, (int) $opening->lines->sum('amount_cents'));
        $this->assertSame(29_519_500, $this->balance($this->bank));
        $this->assertSame(10_000_000, app(Books::class)->fundBalance($fund));
        $this->assertSame(29_519_500 - 7_250_000 - 10_000_000, app(Books::class)->fundBalance(Fund::general()));

        $this->expectExceptionObject(AccountsException::openingExists());
        $this->open();
    }

    #[Test]
    public function when_a_receipt_is_split_then_each_part_goes_to_its_own_account_and_the_bank_takes_the_whole(): void
    {
        $this->open();
        $entry = $this->receive([
            ['account_id' => $this->account('donations'), 'amount' => '200,000', 'memo' => 'Donation'],
            ['account_id' => $this->account('loans-received'), 'amount' => '300,000', 'memo' => 'Loan'],
        ], from: 'M. Kumara');

        $this->assertSame('R2025-0001', $entry->number);
        $this->assertSame(29_519_500 + 50_000_000, $this->balance($this->bank));
        $this->assertSame(-30_000_000, $this->balance(LedgerAccount::byCode('loans-received')));
        $this->assertSame(29_519_500 + 20_000_000, app(Books::class)->fundBalance(Fund::general()));
    }

    #[Test]
    public function when_money_moves_between_bank_and_cash_then_no_fund_changes(): void
    {
        $this->open();
        $general = app(Books::class)->fundBalance(Fund::general());

        $entry = app(RecordTransferInteractor::class)->execute($this->treasurer, TransferRequest::validateAndCreate([
            'entered_on' => '2025-03-06', 'from_account_id' => $this->bank->id, 'to_account_id' => $this->cash->id,
            'amount' => '175,000', 'description' => 'Cheque withdrawal', 'cheque_number' => '12134',
        ]));

        $this->assertSame('J2025-0002', $entry->number);
        $this->assertSame(17_500_000, $this->balance($this->cash));
        $this->assertSame($general, app(Books::class)->fundBalance(Fund::general()));
    }

    #[Test]
    public function when_a_payment_would_take_cash_below_zero_then_it_is_refused_and_nothing_is_saved(): void
    {
        $this->open();

        try {
            $this->pay([['account_id' => $this->account('printing'), 'amount' => '28,000']], $this->cash);
            $this->fail('Cash went below zero.');
        } catch (AccountsException $e) {
            $this->assertSame(AccountsException::cashWouldGoNegative('Cash – Treasurer')->getMessage(), $e->getMessage());
        }

        $this->assertSame(1, JournalEntry::query()->count());
    }

    #[Test]
    public function when_a_payment_is_dated_before_the_cash_came_in_then_it_is_refused(): void
    {
        $this->open();
        $this->receive([['account_id' => $this->account('stalls-sales'), 'amount' => '30,000']], $this->cash, '2025-03-10');

        $this->expectExceptionObject(AccountsException::cashWouldGoNegative('Cash – Treasurer'));
        $this->pay([['account_id' => $this->account('food'), 'amount' => '10,000']], $this->cash, '2025-03-05');
    }

    #[Test]
    public function when_a_restricted_fund_would_spend_more_than_it_was_given_then_it_is_refused(): void
    {
        $this->open();
        $fund = app(AddRestrictedFundInteractor::class)->execute($this->treasurer, RestrictedFundRequest::validateAndCreate(['name' => 'School building']));
        $this->receive([['account_id' => $this->account('donations'), 'amount' => '250,000', 'fund_id' => $fund->id]]);

        $this->expectExceptionObject(AccountsException::fundWouldGoNegative('School building'));
        $this->pay([['account_id' => $this->account('other-expenses'), 'amount' => '300,000', 'fund_id' => $fund->id]]);
    }

    #[Test]
    public function when_a_payment_has_no_bill_and_no_reason_then_it_is_refused(): void
    {
        $this->open();

        $this->expectException(ValidationException::class);
        $this->pay([['account_id' => $this->account('printing'), 'amount' => '1,000']], fields: ['no_evidence_reason' => '']);
    }

    #[Test]
    public function when_an_event_bill_is_paid_then_it_is_the_events_expense_too_and_the_event_fund_is_made(): void
    {
        $this->open();
        $event = Event::plan('WAYO with Sena', CarbonImmutable::parse('2025-03-29 18:00'), 'School grounds', null, null, null, $this->treasurer);
        $event->save();

        $entry = $this->pay([['account_id' => $this->account('printing'), 'amount' => '28,000', 'event_id' => $event->id, 'memo' => 'Flex printing']],
            fields: ['evidence' => UploadedFile::fake()->image('bill.jpg'), 'no_evidence_reason' => null]);

        $fund = Fund::query()->where('event_id', $event->id)->firstOrFail();
        $this->assertSame(FundKind::Event, $fund->kind);
        $expense = EventExpense::query()->where('event_id', $event->id)->firstOrFail();
        $this->assertSame(2_800_000, $expense->amount_cents);
        $this->assertTrue($expense->isVerified());
        $this->assertSame($entry->evidence_path, $expense->receipt_path);
        $this->assertSame(-2_800_000, app(Books::class)->fundBalance($fund));

        $page = app(GetEventFundInteractor::class)->execute($this->treasurer, $event->id);
        $this->assertSame(-2_800_000, $page['book']['balance_cents']);
        $this->assertSame('Bank – ComBank Madampe', $page['book']['rows'][0]['via']);
        $this->assertSame(2_800_000, $page['event_statement']['expenses_cents']);

        app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $entry->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Paid twice']));
        $this->assertTrue($expense->fresh()->isVoided());
        $this->assertSame(0, app(Books::class)->fundBalance($fund));
    }

    #[Test]
    public function when_an_entry_is_reversed_then_a_new_entry_cancels_it_and_it_cannot_be_reversed_twice(): void
    {
        $this->open();
        $entry = $this->receive([['account_id' => $this->account('membership-fees'), 'amount' => '1,000']], $this->cash);

        $reversal = app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $entry->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Entered twice']));

        $this->assertSame('J2025-0002', $reversal->number);
        $this->assertSame('2025-03-20', $reversal->entered_on->toDateString());
        $this->assertSame(0, $this->balance($this->cash));
        $this->assertSame(2, JournalLine::query()->where('journal_entry_id', $entry->id)->count());

        $this->expectExceptionObject(AccountsException::alreadyReversed());
        app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $entry->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Again']));
    }

    #[Test]
    public function when_a_saved_entry_is_changed_or_deleted_then_it_is_refused(): void
    {
        $entry = $this->open();

        try {
            $entry->update(['description' => 'Something else']);
            $this->fail('A saved entry changed.');
        } catch (AccountsException) {
        }

        $this->expectExceptionObject(AccountsException::entryIsFixed());
        $entry->lines->first()->delete();
    }

    #[Test]
    public function when_an_adjustment_does_not_balance_then_it_is_refused(): void
    {
        $this->open();

        $this->expectExceptionObject(AccountsException::unbalanced());
        app(RecordAdjustmentInteractor::class)->execute($this->treasurer, AdjustmentRequest::validateAndCreate([
            'entered_on' => '2025-03-10',
            'description' => 'Gift of trophies',
            'lines' => [
                ['account_id' => $this->account('prizes'), 'debit' => '15,000'],
                ['account_id' => $this->account('sponsorships-in-kind'), 'credit' => '14,000'],
            ],
        ]));
    }

    #[Test]
    public function when_an_event_closes_then_its_surplus_moves_to_the_general_fund_and_the_fund_takes_no_more(): void
    {
        $this->open();
        $event = Event::plan('Cricket carnival', CarbonImmutable::parse('2025-03-17 08:00'), null, null, null, null, $this->treasurer);
        $event->save();
        $this->receive([['account_id' => $this->account('sponsorships'), 'amount' => '50,000', 'event_id' => $event->id]]);
        $fund = Fund::query()->where('event_id', $event->id)->firstOrFail();

        app(RecordFundTransferInteractor::class)->execute($this->treasurer, FundTransferRequest::validateAndCreate([
            'entered_on' => '2025-03-18', 'from_fund_id' => $fund->id, 'to_fund_id' => Fund::general()->id,
            'amount' => '50,000', 'reason' => 'Event closed', 'close_from_fund' => true,
        ]));

        $this->assertTrue($fund->fresh()->isClosed());
        $this->assertSame(0, app(Books::class)->fundBalance($fund));
        $this->assertSame(29_519_500 + 5_000_000, app(Books::class)->fundBalance(Fund::general()));

        $this->expectExceptionObject(AccountsException::fundClosed($fund->name));
        $this->receive([['account_id' => $this->account('sponsorships'), 'amount' => '5,000', 'event_id' => $event->id]]);
    }

    #[Test]
    public function when_the_reviewer_signs_off_then_it_is_recorded_but_nobody_signs_off_their_own_entry(): void
    {
        $opening = $this->open();
        $this->reviewer->assignRole(Role::Treasurer->value);
        $own = $this->receive([['account_id' => $this->account('donations'), 'amount' => '1,000']]);
        $own->forceFill(['entered_by' => $this->reviewer->id])->saveQuietly();

        app(SignOffEntryInteractor::class)->execute($this->reviewer, $opening->id);
        $this->assertSame($this->reviewer->id, $opening->fresh()->signed_off_by);

        $this->expectExceptionObject(AccountsException::cannotSignOwnEntry());
        app(SignOffEntryInteractor::class)->execute($this->reviewer, $own->id);
    }

    #[Test]
    public function when_the_treasurer_tries_to_sign_off_then_they_are_refused(): void
    {
        $opening = $this->open();

        $this->expectExceptionObject(AccountsException::onlyReviewerSignsOff());
        app(SignOffEntryInteractor::class)->execute($this->treasurer, $opening->id);
    }

    #[Test]
    public function when_the_cash_book_is_read_then_it_has_the_balance_brought_down_the_months_lines_and_the_balance_carried_down(): void
    {
        $this->open(cash: '5,000');
        $this->receive([['account_id' => $this->account('membership-fees'), 'amount' => '3,000']], $this->cash, '2025-02-11');
        $this->receive([['account_id' => $this->account('stalls-sales'), 'amount' => '4,400']], $this->cash, '2025-03-17');
        $this->pay([['account_id' => $this->account('membership-cards'), 'amount' => '4,000']], $this->cash, '2025-03-18');

        $page = app(GetCashBookInteractor::class)->execute($this->treasurer, $this->cash->id, MonthRequest::validateAndCreate(['month' => '2025-03']));

        $this->assertSame(800_000, $page['book']['brought_down_cents']);
        $this->assertCount(2, $page['book']['rows']);
        $this->assertSame(1_240_000, $page['book']['rows'][0]['balance_cents']);
        $this->assertSame(840_000, $page['book']['carried_down_cents']);
        $this->assertSame('2025-02', $page['month']['previous']);
        $this->assertNull($page['month']['next']);
    }

    #[Test]
    public function when_money_is_entered_on_the_last_day_of_a_month_then_that_months_balance_and_cash_book_include_it(): void
    {
        // Dates are stored with a time on SQLite ("2025-02-28 00:00:00"), so a plain "<= 2025-02-28" once left the day out.
        $this->open(cash: '5,000');
        $this->receive([['account_id' => $this->account('membership-fees'), 'amount' => '3,000']], $this->cash, '2025-02-28');

        $this->assertSame(800_000, app(Books::class)->balance($this->cash, CarbonImmutable::parse('2025-02-28')));
        $page = app(GetCashBookInteractor::class)->execute($this->treasurer, $this->cash->id, MonthRequest::validateAndCreate(['month' => '2025-02']));
        $this->assertCount(1, $page['book']['rows']);
        $this->assertSame(800_000, $page['book']['carried_down_cents']);
        $trial = app(GetTrialBalanceInteractor::class)->execute($this->reviewer, MonthRequest::validateAndCreate(['month' => '2025-02']));
        $this->assertSame(800_000, collect($trial['rows'])->firstWhere('id', $this->cash->id)['debit_cents'] ?? null);
    }

    #[Test]
    public function when_the_trial_balance_is_drawn_then_debits_equal_credits(): void
    {
        $this->open();
        $this->receive([['account_id' => $this->account('donations'), 'amount' => '200,000'], ['account_id' => $this->account('loans-received'), 'amount' => '300,000']]);
        $this->pay([['account_id' => $this->account('sound-lights'), 'amount' => '20,000']]);

        $page = app(GetTrialBalanceInteractor::class)->execute($this->reviewer, MonthRequest::validateAndCreate(['month' => '2025-03']));

        $this->assertTrue($page['balanced']);
        $this->assertSame(29_519_500 + 50_000_000, $page['total_debit_cents']);
    }

    #[Test]
    public function when_an_official_receipt_is_printed_then_it_has_the_amount_in_words(): void
    {
        $this->open();
        $entry = $this->receive([['account_id' => $this->account('donations'), 'amount' => '25,000.50']], from: 'Dilini Rathnayake');

        $file = app(ExportReceiptPdfInteractor::class)->execute($this->treasurer, $entry->id);

        $this->assertSame('receipt-R2025-0001.pdf', $file->filename);
        $this->assertSame('Dilini Rathnayake', $this->pdfs->receipts[0]->receivedFrom);
        $this->assertSame('Rupees twenty-five thousand and cents fifty only', $this->pdfs->receipts[0]->amountInWords);
        $this->assertSame('Rupees one million one hundred seventy thousand only', RupeesInWords::of(117_000_000));
    }

    #[Test]
    public function when_the_financial_year_starts_in_april_then_march_numbers_belong_to_the_year_before(): void
    {
        config(['accounts.financial_year_starts' => 4]);
        $this->open(on: '2024-04-01');

        $entry = $this->receive([['account_id' => $this->account('donations'), 'amount' => '1,000']]);

        $this->assertSame('R2024-0001', $entry->number);
    }

    #[Test]
    public function when_someone_without_the_role_asks_then_the_books_are_closed_to_them(): void
    {
        $this->open();
        $member = User::factory()->create();
        $member->assignRole(Role::EventAdmin->value);

        $this->actingAs($member)->get('/admin/accounts')->assertForbidden();
        $this->actingAs($this->reviewer)->get('/admin/accounts')->assertOk();
        $this->actingAs($this->reviewer)->post('/admin/accounts/receipts', [])->assertSessionHasErrors();

        $this->expectExceptionObject(AccountsException::onlyBookkeepers());
        app(RecordReceiptInteractor::class)->execute($this->reviewer, ReceiptRequest::validateAndCreate([
            'entered_on' => '2025-03-03', 'money_account_id' => $this->bank->id, 'counterparty' => 'X', 'description' => 'Y',
            'lines' => [['account_id' => $this->account('donations'), 'amount' => '1,000']],
        ]));
    }
}
