<?php

declare(strict_types=1);

namespace App\Accounts\Tests;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\AddAdvanceInteractor;
use App\Accounts\UseCases\AddEquipmentInteractor;
use App\Accounts\UseCases\ApprovePaymentInteractor;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\DisposeEquipmentInteractor;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\ForgiveLoanInteractor;
use App\Accounts\UseCases\GetAdvancesInteractor;
use App\Accounts\UseCases\GetBooksChoicesInteractor;
use App\Accounts\UseCases\GetLoansInteractor;
use App\Accounts\UseCases\HandOverEquipmentInteractor;
use App\Accounts\UseCases\OwnBalances;
use App\Accounts\UseCases\PayAdvanceInteractor;
use App\Accounts\UseCases\RecordGiftInKindInteractor;
use App\Accounts\UseCases\RecordLoanInteractor;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\RecordPaymentInteractor;
use App\Accounts\UseCases\RecordReceiptInteractor;
use App\Accounts\UseCases\RefundAdvanceInteractor;
use App\Accounts\UseCases\RepayLoanInteractor;
use App\Accounts\UseCases\Requests\AdvanceRequest;
use App\Accounts\UseCases\Requests\DisposalRequest;
use App\Accounts\UseCases\Requests\EquipmentRequest;
use App\Accounts\UseCases\Requests\ForgiveLoanRequest;
use App\Accounts\UseCases\Requests\GiftInKindRequest;
use App\Accounts\UseCases\Requests\HandOverEquipmentRequest;
use App\Accounts\UseCases\Requests\LoanRequest;
use App\Accounts\UseCases\Requests\MovementRequest;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\Accounts\UseCases\Requests\ReceiptRequest;
use App\Accounts\UseCases\Requests\ReverseEntryRequest;
use App\Accounts\UseCases\Requests\SettleAdvanceRequest;
use App\Accounts\UseCases\ReverseJournalEntryInteractor;
use App\Accounts\UseCases\SettleAdvanceInteractor;
use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventExpense;
use App\Events\Testing\FakeReceiptStore;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Events\UseCases\RecordEventExpenseInteractor;
use App\Events\UseCases\Requests\EventExpenseRequest;
use App\Events\UseCases\Requests\VerifyExpenseRequest;
use App\Events\UseCases\VerifyEventExpenseInteractor;
use App\Foundation\Testing\TestCase;
use App\Fundraising\Entities\Models\Supporter;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;

/** Phase 4: loans, supplier advances and agreed fees, gifts in kind and the equipment register. */
final class LoansAdvancesEquipmentTest extends TestCase
{
    private User $treasurer;

    private User $reviewer;

    private LedgerAccount $bank;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2025-04-10 10:00');
        $this->treasurer = User::factory()->create(['name' => 'Tharindu Perera']);
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->reviewer = User::factory()->create(['name' => 'Saman Fernando']);
        $this->reviewer->assignRole(Role::FinanceReviewer->value);
        $this->bank = LedgerAccount::byCode('bank');
        $this->app->instance(ReceiptStore::class, new FakeReceiptStore);

        $this->event = Event::plan('WAYO with Sena', CarbonImmutable::parse('2025-04-29 18:00'), null, null, null, 2, $this->treasurer);
        $this->event->status = EventStatus::OnSale;
        $this->event->save();

        app(RecordOpeningPositionInteractor::class)->execute($this->treasurer, OpeningPositionRequest::validateAndCreate([
            'opens_on' => '2025-03-01',
            'balances' => [
                ['account_id' => $this->bank->id, 'amount' => '500,000'],
                ['account_id' => LedgerAccount::byCode('loans-received')->id, 'amount' => '72,500'],
                ['account_id' => LedgerAccount::byCode('equipment')->id, 'amount' => '120,000'],
            ],
        ]));
    }

    private function balance(string $code): int
    {
        return app(Books::class)->balance(LedgerAccount::byCode($code));
    }

    private function lend(string $amount, array $more = []): Loan
    {
        return app(RecordLoanInteractor::class)->execute($this->treasurer, LoanRequest::validateAndCreate([
            'lender' => 'M. Kumara', 'received_on' => '2025-04-01', 'amount' => $amount, 'money_account_id' => $this->bank->id, ...$more,
        ]));
    }

    private function movement(string $amount, array $more = []): MovementRequest
    {
        return MovementRequest::validateAndCreate(['entered_on' => '2025-04-05', 'money_account_id' => $this->bank->id, 'amount' => $amount, 'no_evidence_reason' => 'Acknowledged in writing', ...$more]);
    }

    private function band(array $more = []): SupplierAdvance
    {
        return app(AddAdvanceInteractor::class)->execute($this->treasurer, AdvanceRequest::validateAndCreate([
            'supplier' => 'Flashback', 'description' => 'Band for the dinner dance', 'event_id' => $this->event->id, 'agreed' => '350,000', ...$more,
        ]));
    }

    #[Test]
    public function when_a_member_lends_money_then_it_is_owed_back_and_no_fund_changes(): void
    {
        $loan = $this->lend('300,000', ['event_id' => $this->event->id]);

        $this->assertSame(80_000_000, $this->balance('bank'));
        $this->assertSame(30_000_000, app(OwnBalances::class)->of($loan));
        $this->assertSame(0, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
        $this->assertSame('Loan from M. Kumara for WAYO with Sena (29 Apr 2025)', JournalEntry::query()->where('kind', EntryKind::Receipt)->sole()->description);
    }

    #[Test]
    public function when_a_loan_is_repaid_then_never_more_than_is_owed_and_a_reversal_puts_it_back(): void
    {
        $loan = $this->lend('300,000');

        try {
            app(RepayLoanInteractor::class)->execute($this->treasurer, $loan->id, $this->movement('300,001'));
            $this->fail('More was repaid than was owed.');
        } catch (AccountsException $e) {
            $this->assertSame(['amount' => 'Only Rs. 300,000.00 is still owed on this loan.'], $e->errors());
        }
        $repayment = app(RepayLoanInteractor::class)->execute($this->treasurer, $loan->id, $this->movement('100,000'));
        $this->assertSame(20_000_000, app(OwnBalances::class)->of($loan));

        app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $repayment->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Cheque bounced']));
        $this->assertSame(30_000_000, app(OwnBalances::class)->of($loan));

        $row = collect(app(GetLoansInteractor::class)->execute($this->treasurer)['loans'])->firstWhere('id', $loan->id);
        $this->assertSame(0, $row['repaid_cents']);
        $this->assertSame(['Received', 'Repaid', 'Repaid (reversed)'], array_column($row['movements'], 'what'));
    }

    #[Test]
    public function when_a_lender_forgives_their_loan_then_it_becomes_a_donation_to_what_it_was_lent_for(): void
    {
        $loan = $this->lend('300,000', ['event_id' => $this->event->id]);

        app(ForgiveLoanInteractor::class)->execute($this->treasurer, $loan->id, ForgiveLoanRequest::validateAndCreate(['entered_on' => '2025-04-08', 'amount' => '100,000']));

        $this->assertSame(20_000_000, app(OwnBalances::class)->of($loan));
        $this->assertSame(-10_000_000, $this->balance('donations'));
        $this->assertSame(10_000_000, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
        $this->assertSame(80_000_000, $this->balance('bank'));
    }

    #[Test]
    public function when_loans_still_owed_at_the_opening_are_recorded_then_they_share_out_the_opening_balance(): void
    {
        $first = $this->lend('50,000', ['lender' => 'R. Silva', 'in_opening' => true, 'money_account_id' => null]);

        $this->assertSame(5_000_000, app(OwnBalances::class)->of($first));
        $this->assertSame(1, JournalEntry::query()->count(), 'A loan in the opening balance moves no money.');
        try {
            $this->lend('25,000', ['lender' => 'K. Dias', 'in_opening' => true]);
            $this->fail('More loans were given out than the opening balance holds.');
        } catch (AccountsException $e) {
            $this->assertSame(['in_opening' => 'Only Rs. 22,500.00 of the opening balance of Loans received is not yet given out.'], $e->errors());
        }
        $this->assertSame(2_250_000, app(GetLoansInteractor::class)->execute($this->treasurer)['opening_unclaimed_cents']);
    }

    #[Test]
    public function when_one_deposit_is_part_donation_and_part_loan_then_the_loan_is_from_whoever_paid_it_in(): void
    {
        app(RecordReceiptInteractor::class)->execute($this->treasurer, ReceiptRequest::validateAndCreate([
            'entered_on' => '2025-04-02', 'money_account_id' => $this->bank->id, 'counterparty' => 'M. Kumara', 'description' => 'Donation and loan',
            'lines' => [
                ['account_id' => LedgerAccount::byCode('donations')->id, 'amount' => '200,000'],
                ['account_id' => LedgerAccount::byCode('loans-received')->id, 'amount' => '300,000', 'memo' => 'Repaid after the event'],
            ],
        ]));

        $loan = Loan::query()->sole();
        $this->assertSame('M. Kumara', $loan->lender);
        $this->assertSame('Repaid after the event', $loan->terms);
        $this->assertSame(30_000_000, app(OwnBalances::class)->of($loan));
    }

    #[Test]
    public function when_the_pay_form_names_a_loan_or_an_advance_then_it_is_sent_to_their_own_page(): void
    {
        $this->expectExceptionObject(AccountsException::keptOnItsOwnPage('Advances paid', 'Advances'));

        app(RecordPaymentInteractor::class)->execute($this->treasurer, PaymentRequest::validateAndCreate([
            'entered_on' => '2025-04-02', 'money_account_id' => $this->bank->id, 'counterparty' => 'Flashback', 'description' => 'Advance',
            'no_evidence_reason' => 'None', 'lines' => [['account_id' => LedgerAccount::byCode('advances-paid')->id, 'amount' => '100,000']],
        ]));
    }

    #[Test]
    public function when_a_repayment_is_above_the_approval_limit_then_the_loan_goes_down_only_once_approved(): void
    {
        config(['accounts.approval_limit' => 50_000]);
        $loan = $this->lend('300,000');

        $waiting = app(RepayLoanInteractor::class)->execute($this->treasurer, $loan->id, $this->movement('100,000'));
        $this->assertInstanceOf(PaymentApproval::class, $waiting);
        $this->assertSame(30_000_000, app(OwnBalances::class)->of($loan));

        $entry = app(ApprovePaymentInteractor::class)->execute($this->reviewer, $waiting->id);
        $this->assertSame('Repayment of the loan from M. Kumara', $entry->description);
        $this->assertSame(20_000_000, app(OwnBalances::class)->of($loan));
    }

    #[Test]
    public function when_the_bands_bill_is_paid_from_its_advances_then_the_event_spends_it_and_the_advance_is_used_up(): void
    {
        $band = $this->band();
        app(PayAdvanceInteractor::class)->execute($this->treasurer, $band->id, $this->movement('100,000'));
        app(PayAdvanceInteractor::class)->execute($this->treasurer, $band->id, $this->movement('200,000'));

        $this->assertSame(0, app(Books::class)->fundBalance(Fund::forEvent($this->event)), 'An advance is not spent yet.');
        $row = app(GetAdvancesInteractor::class)->execute($this->treasurer)['advances'][0];
        $this->assertSame(30_000_000, $row['held_cents']);
        $this->assertSame(5_000_000, $row['due_cents']);
        $advance = app(GetBooksChoicesInteractor::class)->execute($this->treasurer, $this->event)['advances'][0];
        $this->assertSame('Advance to Flashback (Band for the dinner dance)', $advance['name']);

        try {
            app(RecordEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, EventExpenseRequest::validateAndCreate([
                'amount' => '350,000', 'category' => 'sound_lights', 'payee' => 'Flashback', 'spent_on' => '2025-04-09', 'paid_from_account_id' => $advance['id'],
            ]));
            $this->fail('A bill bigger than the advance was set against it.');
        } catch (AccountsException $e) {
            $this->assertSame(['paid_from_account_id' => 'Only Rs. 300,000.00 of this advance is left.'], $e->errors());
        }
        $this->assertSame(0, EventExpense::query()->count(), 'The refused bill is not kept.');

        // Entered by one of the event's organisers, then verified by the treasurer as paid from the advance.
        $organiser = User::factory()->create();
        $organiser->assignRole(Role::EventAdmin->value);
        $this->event->admins()->attach($organiser->id);
        $part = app(RecordEventExpenseInteractor::class)->execute($organiser, $this->event->id, EventExpenseRequest::validateAndCreate([
            'amount' => '300,000', 'category' => 'sound_lights', 'payee' => 'Flashback', 'spent_on' => '2025-04-09',
        ]));
        app(VerifyEventExpenseInteractor::class)->execute($this->treasurer, $this->event->id, $part->id, VerifyExpenseRequest::from(['paid_from_account_id' => $advance['id']]));

        $this->assertSame(30_000_000, $this->balance('sound-lights'));
        $this->assertSame(0, app(OwnBalances::class)->of($band));
        $this->assertSame(-30_000_000, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
        $this->assertSame(50_000_000 - 30_000_000, $this->balance('bank'), 'The bill moved no money.');
        $this->assertSame([], app(GetBooksChoicesInteractor::class)->execute($this->treasurer, $this->event)['advances']);
    }

    #[Test]
    public function when_an_advance_not_for_an_event_is_billed_then_the_rest_comes_back_and_an_events_advance_is_billed_on_the_event(): void
    {
        $printer = app(AddAdvanceInteractor::class)->execute($this->treasurer, AdvanceRequest::validateAndCreate(['supplier' => 'Kasun Printers', 'description' => 'Membership cards']));
        app(PayAdvanceInteractor::class)->execute($this->treasurer, $printer->id, $this->movement('20,000'));

        app(SettleAdvanceInteractor::class)->execute($this->treasurer, $printer->id, SettleAdvanceRequest::validateAndCreate([
            'entered_on' => '2025-04-08', 'account_id' => LedgerAccount::byCode('membership-cards')->id, 'amount' => '18,500', 'no_evidence_reason' => 'Bill lost',
        ]));
        try {
            app(RefundAdvanceInteractor::class)->execute($this->treasurer, $printer->id, $this->movement('2,000'));
            $this->fail('More came back than the advance held.');
        } catch (AccountsException $e) {
            $this->assertSame(['amount' => 'Only Rs. 1,500.00 of this advance is left.'], $e->errors());
        }
        app(RefundAdvanceInteractor::class)->execute($this->treasurer, $printer->id, $this->movement('1,500'));

        $this->assertSame(0, app(OwnBalances::class)->of($printer));
        $this->assertSame(1_850_000, $this->balance('membership-cards'));
        $this->assertSame(50_000_000 - 1_850_000, $this->balance('bank'));

        $band = $this->band();
        app(PayAdvanceInteractor::class)->execute($this->treasurer, $band->id, $this->movement('100,000'));
        $this->expectExceptionObject(AccountsException::advanceForEvent('WAYO with Sena'));
        app(SettleAdvanceInteractor::class)->execute($this->treasurer, $band->id, SettleAdvanceRequest::validateAndCreate([
            'entered_on' => '2025-04-08', 'account_id' => LedgerAccount::byCode('sound-lights')->id, 'amount' => '100,000', 'no_evidence_reason' => 'None',
        ]));
    }

    #[Test]
    public function when_trophies_are_given_instead_of_money_then_income_and_cost_both_show_and_no_money_moves(): void
    {
        $supporter = Supporter::factory()->create(['name' => 'Lanka Sports']);

        $entry = app(RecordGiftInKindInteractor::class)->execute($this->treasurer, GiftInKindRequest::validateAndCreate([
            'received_on' => '2025-04-05', 'supporter_id' => $supporter->id, 'description' => '12 trophies', 'account_id' => LedgerAccount::byCode('prizes')->id,
            'value' => '45,000', 'event_id' => $this->event->id, 'valued_how' => "the shop's price list",
        ]));

        $this->assertSame(EntryKind::InKind, $entry->kind);
        $this->assertStringStartsWith('J2025-', $entry->number);
        $this->assertSame('Gift in kind from Lanka Sports: 12 trophies', $entry->description);
        $this->assertSame(4_500_000, $this->balance('prizes'));
        $this->assertSame(-4_500_000, $this->balance('sponsorships-in-kind'));
        $this->assertSame(0, app(Books::class)->fundBalance(Fund::forEvent($this->event)));
        $this->assertSame(50_000_000, $this->balance('bank'));
    }

    #[Test]
    public function when_a_projector_is_bought_and_later_sold_for_less_then_it_leaves_the_balance_sheet_with_the_loss(): void
    {
        config(['accounts.equipment_limit' => 25_000]);
        $buy = fn (string $cost) => app(AddEquipmentInteractor::class)->execute($this->treasurer, EquipmentRequest::validateAndCreate([
            'name' => 'Epson projector', 'how' => 'bought', 'acquired_on' => '2025-04-02', 'cost' => $cost, 'money_account_id' => $this->bank->id,
            'bought_from' => 'Abans', 'no_evidence_reason' => 'Bill to follow', 'holder' => 'Tharindu Perera',
        ]));

        try {
            $buy('20,000');
            $this->fail('Equipment under the limit went on the balance sheet.');
        } catch (AccountsException $e) {
            $this->assertArrayHasKey('cost', $e->errors());
        }
        $projector = $buy('85,000');
        $this->assertTrue($projector->on_books);
        $this->assertSame(12_000_000 + 8_500_000, $this->balance('equipment'));

        app(HandOverEquipmentInteractor::class)->execute($this->treasurer, $projector->id, HandOverEquipmentRequest::validateAndCreate(['holder' => 'Nimal Silva', 'location' => 'School office']));
        $this->assertSame('Nimal Silva', $projector->fresh()->holder);

        $entry = app(DisposeEquipmentInteractor::class)->execute($this->treasurer, $projector->id, DisposalRequest::validateAndCreate([
            'disposed_on' => '2025-04-09', 'how' => 'sold', 'proceeds' => '60,000', 'money_account_id' => $this->bank->id,
        ]));
        $this->assertSame(EntryKind::Receipt, $entry->kind);
        $this->assertSame(12_000_000, $this->balance('equipment'));
        $this->assertSame(2_500_000, $this->balance('other-expenses'));
        $this->assertSame('Sold for Rs. 60,000.00', $projector->fresh()->disposal_note);

        $this->expectExceptionObject(AccountsException::alreadyDisposed());
        app(HandOverEquipmentInteractor::class)->execute($this->treasurer, $projector->id, HandOverEquipmentRequest::validateAndCreate(['holder' => 'Someone']));
    }

    #[Test]
    public function when_equipment_owned_at_the_opening_or_kept_off_the_balance_sheet_is_listed_then_only_the_register_changes(): void
    {
        $chairs = app(AddEquipmentInteractor::class)->execute($this->treasurer, EquipmentRequest::validateAndCreate(['name' => '50 plastic chairs', 'how' => 'in_opening', 'cost' => '120,000']));
        $banner = app(AddEquipmentInteractor::class)->execute($this->treasurer, EquipmentRequest::validateAndCreate(['name' => 'Flex banner', 'how' => 'not_on_books']));

        $this->assertSame(12_000_000, app(OwnBalances::class)->of($chairs));
        $this->assertFalse($banner->on_books);
        $this->assertSame(1, JournalEntry::query()->count());

        $this->assertNull(app(DisposeEquipmentInteractor::class)->execute($this->treasurer, $banner->id, DisposalRequest::validateAndCreate(['disposed_on' => '2025-04-09', 'how' => 'scrapped'])));
        $given = app(DisposeEquipmentInteractor::class)->execute($this->treasurer, $chairs->id, DisposalRequest::validateAndCreate(['disposed_on' => '2025-04-09', 'how' => 'given_away', 'note' => 'to the school']));
        $this->assertSame(EntryKind::Adjustment, $given->kind);
        $this->assertSame(0, $this->balance('equipment'));
        $this->assertSame(12_000_000, $this->balance('other-expenses'));
        $this->assertSame('Given away: to the school', EquipmentItem::query()->find($chairs->id)->disposal_note);
    }
}
