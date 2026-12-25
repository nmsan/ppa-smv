<?php

declare(strict_types=1);

namespace App\Accounts\Tests;

use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\Entities\Models\BankStatementLine;
use App\Accounts\Entities\Models\CashCount;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\IO\Statements\SpreadsheetStatementReader;
use App\Accounts\Testing\FakeBankStatementReader;
use App\Accounts\UseCases\ApprovePaymentInteractor;
use App\Accounts\UseCases\BankMatcher;
use App\Accounts\UseCases\BankReconciliations;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\CloseMonthInteractor;
use App\Accounts\UseCases\Contracts\BankStatementReader;
use App\Accounts\UseCases\EnterStatementLineInteractor;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\GetCashCountsInteractor;
use App\Accounts\UseCases\ImportBankStatementInteractor;
use App\Accounts\UseCases\MarkInOpeningBalanceInteractor;
use App\Accounts\UseCases\MatchBankLinesInteractor;
use App\Accounts\UseCases\PrepareReconciliationInteractor;
use App\Accounts\UseCases\RecordCashCountInteractor;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\RecordPaymentInteractor;
use App\Accounts\UseCases\RecordReceiptInteractor;
use App\Accounts\UseCases\RejectPaymentInteractor;
use App\Accounts\UseCases\ReopenMonthInteractor;
use App\Accounts\UseCases\Requests\CashCountRequest;
use App\Accounts\UseCases\Requests\MatchRequest;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\Accounts\UseCases\Requests\ReceiptRequest;
use App\Accounts\UseCases\Requests\ReconciliationRequest;
use App\Accounts\UseCases\Requests\ReverseEntryRequest;
use App\Accounts\UseCases\Requests\StatementEntryRequest;
use App\Accounts\UseCases\Requests\StatementUploadRequest;
use App\Accounts\UseCases\ReverseJournalEntryInteractor;
use App\Accounts\UseCases\SignOffCashCountInteractor;
use App\Accounts\UseCases\SignOffMonthInteractor;
use App\Accounts\UseCases\SignOffReconciliationInteractor;
use App\Accounts\UseCases\StatementRow;
use App\Events\Testing\FakeReceiptStore;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\RecordMembershipPaymentInteractor;
use App\Membership\UseCases\Requests\RecordMembershipPaymentRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use ZipArchive;

/** Phase 3: the bank statement matched to the books, the monthly reconciliation, cash counts, payment approval and month close. */
final class ReconciliationTest extends TestCase
{
    private User $treasurer;

    private User $reviewer;

    private LedgerAccount $bank;

    private FakeBankStatementReader $reader;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2025-04-10 10:00');
        $this->treasurer = User::factory()->create(['name' => 'Tharindu Perera']);
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->reviewer = User::factory()->create(['name' => 'Saman Fernando']);
        $this->reviewer->assignRole(Role::FinanceReviewer->value);
        $this->bank = LedgerAccount::byCode('bank');
        $this->reader = new FakeBankStatementReader;
        $this->app->instance(BankStatementReader::class, $this->reader);
        $this->app->instance(ReceiptStore::class, new FakeReceiptStore);

        app(RecordOpeningPositionInteractor::class)->execute($this->treasurer, OpeningPositionRequest::validateAndCreate([
            'opens_on' => '2025-03-01',
            'balances' => [['account_id' => $this->bank->id, 'amount' => '100,000'], ['account_id' => LedgerAccount::byCode('cash-treasurer')->id, 'amount' => '5,000']],
        ]));
    }

    private function receive(string $amount, string $on, string $from = 'A past pupil', ?string $reference = null): JournalEntry
    {
        return app(RecordReceiptInteractor::class)->execute($this->treasurer, ReceiptRequest::validateAndCreate([
            'entered_on' => $on, 'money_account_id' => $this->bank->id, 'counterparty' => $from, 'description' => 'Received',
            'reference' => $reference, 'lines' => [['account_id' => LedgerAccount::byCode('donations')->id, 'amount' => $amount]],
        ]));
    }

    private function pay(string $amount, string $on, ?string $cheque = null): JournalEntry|PaymentApproval
    {
        return app(RecordPaymentInteractor::class)->execute($this->treasurer, PaymentRequest::validateAndCreate([
            'entered_on' => $on, 'money_account_id' => $this->bank->id, 'counterparty' => 'Kasun Printers', 'description' => 'Printing',
            'cheque_number' => $cheque, 'no_evidence_reason' => 'Bill to follow',
            'lines' => [['account_id' => LedgerAccount::byCode('printing')->id, 'amount' => $amount]],
        ]));
    }

    /** @param  list<StatementRow>  $rows  @return array{statement: \App\Accounts\Entities\Models\BankStatement, matched: int} */
    private function upload(array $rows): array
    {
        $this->reader->willRead($rows);

        return app(ImportBankStatementInteractor::class)->execute($this->treasurer, $this->bank->id,
            StatementUploadRequest::validateAndCreate(['file' => UploadedFile::fake()->createWithContent('statement.csv', 'x')]));
    }

    private function row(string $on, int $rupees, string $description = 'CEFT', ?string $reference = null, ?int $balance = null): StatementRow
    {
        return new StatementRow(CarbonImmutable::parse($on), $description, $rupees * 100, $reference, $balance === null ? null : $balance * 100);
    }

    private function bankLine(JournalEntry $entry): JournalLine
    {
        return $entry->lines->firstOrFail(fn (JournalLine $l) => $l->ledger_account_id === $this->bank->id);
    }

    private function reconcile(string $month, string $statementBalance): void
    {
        app(PrepareReconciliationInteractor::class)->execute($this->treasurer, $this->bank->id, CarbonImmutable::parse($month.'-01'),
            ReconciliationRequest::validateAndCreate(['statement_balance' => $statementBalance]));
    }

    private function closeMarch(): void
    {
        app(CloseMonthInteractor::class)->execute($this->treasurer, CarbonImmutable::parse('2025-03-01'));
    }

    private function countTreasurersCash(string $counted, string $on = '2025-03-31'): CashCount
    {
        return app(RecordCashCountInteractor::class)->execute($this->treasurer, CashCountRequest::validateAndCreate([
            'account_id' => LedgerAccount::byCode('cash-treasurer')->id, 'counted_on' => $on, 'counted' => $counted, 'witness' => 'Nimal Silva',
        ]));
    }

    #[Test]
    public function when_a_cash_account_has_never_been_counted_then_the_cash_counts_page_still_opens(): void
    {
        $page = app(GetCashCountsInteractor::class)->execute($this->treasurer);

        $treasurer = collect($page['accounts'])->firstWhere('name', LedgerAccount::byCode('cash-treasurer')->name);
        $this->assertSame([500_000, null], [$treasurer['balance_cents'], $treasurer['last_counted_on']]);
    }

    #[Test]
    public function when_a_bank_csv_has_account_details_above_its_headings_then_the_transactions_are_read_signed_from_our_side(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'stmt');
        file_put_contents($path, "\xEF\xBB\xBFCommercial Bank of Ceylon PLC\nAccount,8001234567\n\nTxn Date,Description,Cheque No,Debit,Credit,Balance\n"
            ."03/03/2025,CEFT A PERERA,,,\"25,000.00\",\"125,000.00\"\n05/03/2025,CHQ 000123,000123,\"28,000.00\",,\"97,000.00\"\n,Total,,\"28,000.00\",\"25,000.00\",\n");

        $rows = (new SpreadsheetStatementReader)->read($path, 'statement.csv');

        $this->assertCount(2, $rows);
        $this->assertSame('2025-03-03', $rows[0]->on->toDateString());
        $this->assertSame(2_500_000, $rows[0]->amountCents);
        $this->assertSame(12_500_000, $rows[0]->balanceCents);
        $this->assertSame(-2_800_000, $rows[1]->amountCents);
        $this->assertSame('000123', $rows[1]->reference);
    }

    #[Test]
    public function when_the_statement_is_an_excel_file_then_its_first_sheet_is_read(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Date</t></si><si><t>Narration</t></si><si><t>Amount</t></si><si><t>SERVICE CHARGE</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
            .'<row r="2"><c r="A2"><v>45747</v></c><c r="B2" t="s"><v>3</v></c><c r="C2"><v>-150</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        $rows = (new SpreadsheetStatementReader)->read($path, 'statement.xlsx');

        $this->assertSame('2025-03-31', $rows[0]->on->toDateString());
        $this->assertSame('SERVICE CHARGE', $rows[0]->description);
        $this->assertSame(-15_000, $rows[0]->amountCents);
    }

    #[Test]
    public function when_a_statement_is_uploaded_twice_then_its_lines_are_taken_in_once_and_exact_pairs_match_on_their_own(): void
    {
        $receipt = $this->receive('25,000', '2025-03-03', reference: 'CEFT-881');
        $rows = [$this->row('2025-02-27', 500, 'Before the books'), $this->row('2025-03-04', 25_000, 'CEFT 881 A PERERA', null, 125_000), $this->row('2025-03-31', -150, 'SERVICE CHARGE')];

        $first = $this->upload($rows);
        $second = $this->upload($rows);

        $this->assertSame(2, $first['statement']->lines_added);
        $this->assertSame(1, $first['statement']->lines_before_books);
        $this->assertSame(1, $first['matched']);
        $this->assertSame(0, $second['statement']->lines_added);
        $this->assertSame(2, $second['statement']->lines_already_in);
        $this->assertSame(2, BankStatementLine::query()->count());
        $this->assertTrue($this->bankLine($receipt)->bankMatches()->exists());
    }

    #[Test]
    public function when_two_equal_payments_could_each_be_the_bank_line_then_neither_is_matched_on_its_own(): void
    {
        $this->receive('5,000', '2025-03-03');
        $this->receive('5,000', '2025-03-04');

        $result = $this->upload([$this->row('2025-03-04', 5_000)]);

        $this->assertSame(0, $result['matched']);
    }

    #[Test]
    public function when_four_peoples_money_went_in_as_one_deposit_then_it_is_suggested_and_matched_as_one(): void
    {
        $entries = [$this->receive('2,500', '2025-03-10', 'Kasun'), $this->receive('2,500', '2025-03-10', 'Amali'), $this->receive('5,000', '2025-03-11', 'Ruwan'), $this->receive('1,000', '2025-03-11', 'Dilini')];
        $this->upload([$this->row('2025-03-12', 11_000, 'CASH DEPOSIT')]);
        $matcher = app(BankMatcher::class);
        $suggestions = $matcher->suggestions($matcher->unmatchedStatementLines($this->bank), $matcher->unmatchedBookLines($this->bank));

        $this->assertCount(4, $suggestions[0]['journal_line_ids']);

        try {
            app(MatchBankLinesInteractor::class)->execute($this->treasurer, $this->bank->id, MatchRequest::from([
                'statement_line_ids' => $suggestions[0]['statement_line_ids'], 'journal_line_ids' => array_slice($suggestions[0]['journal_line_ids'], 0, 3),
            ]));
            $this->fail('Lines that do not add up were matched.');
        } catch (AccountsException $e) {
            $this->assertStringContainsString('must come to the same amount', $e->getMessage());
        }

        app(MatchBankLinesInteractor::class)->execute($this->treasurer, $this->bank->id, MatchRequest::from($suggestions[0]));
        foreach ($entries as $entry) {
            $this->assertTrue($this->bankLine($entry)->bankMatches()->exists());
        }
    }

    #[Test]
    public function when_a_line_only_the_statement_shows_is_entered_then_it_is_posted_and_matched_in_one_go(): void
    {
        $this->upload([$this->row('2025-03-31', -150, 'SERVICE CHARGE'), $this->row('2025-03-31', 320, 'INTEREST CREDIT')]);
        [$charge, $interest] = BankStatementLine::query()->orderBy('position')->get()->all();

        $entry = app(EnterStatementLineInteractor::class)->execute($this->treasurer, $charge->id, StatementEntryRequest::from(['as' => 'charges']));
        app(EnterStatementLineInteractor::class)->execute($this->treasurer, $interest->id, StatementEntryRequest::from(['as' => 'interest']));

        $this->assertSame('V2025-0001', $entry->number);
        $this->assertSame(15_000, app(Books::class)->balance(LedgerAccount::byCode('bank-charges')));
        $this->assertSame(10_000_000 - 15_000 + 32_000, app(Books::class)->balance($this->bank));
        $this->assertSame(0, BankStatementLine::query()->unmatched()->count());
    }

    #[Test]
    public function when_a_cheque_is_not_yet_presented_then_it_reconciles_the_statement_to_the_books(): void
    {
        $this->pay('28,000', '2025-03-28', '000123');
        $deposit = $this->receive('10,000', '2025-03-31');
        $this->upload([$this->row('2025-04-01', 10_000, 'CASH DEPOSIT'), $this->row('2025-04-02', -28_000, 'CHQ 000123', '000123')]);
        $figures = app(BankReconciliations::class)->figures($this->bank, CarbonImmutable::parse('2025-03-01'), 10_000_000);

        $this->assertSame(2_800_000, $figures['not_presented_cents']);
        $this->assertSame(1_000_000, $figures['not_credited_cents']);
        $this->assertSame(0, $figures['difference_cents']);
        $this->assertTrue($this->bankLine($deposit)->bankMatches()->exists());

        try {
            $this->reconcile('2025-03', '99,000');
            $this->fail('A reconciliation that does not agree was accepted.');
        } catch (AccountsException $e) {
            $this->assertArrayHasKey('statement_balance', $e->errors());
        }
        $this->reconcile('2025-03', '100,000');
    }

    #[Test]
    public function when_a_line_on_the_statement_is_not_in_the_books_then_the_month_cannot_be_reconciled(): void
    {
        $this->upload([$this->row('2025-03-31', -150, 'SERVICE CHARGE', null, 99_850)]);

        $this->expectExceptionObject(AccountsException::statementLinesNotInBooks(1));
        $this->reconcile('2025-03', '99,850');
    }

    #[Test]
    public function when_a_cheque_written_before_the_books_started_is_presented_then_it_is_explained_by_the_opening_balance(): void
    {
        $this->upload([$this->row('2025-04-03', -2_000, 'CHQ 000099', '000099')]);
        $line = BankStatementLine::query()->sole();

        app(MarkInOpeningBalanceInteractor::class)->execute($this->treasurer, $this->bank->id, MatchRequest::from(['statement_line_ids' => [$line->id]]));

        // At the end of March the bank still had the 2,000 the books had already paid out.
        $figures = app(BankReconciliations::class)->figures($this->bank, CarbonImmutable::parse('2025-03-01'), 10_200_000);
        $this->assertSame(200_000, $figures['not_presented_cents']);
        $this->assertSame(0, $figures['difference_cents']);
    }

    #[Test]
    public function when_an_entry_and_its_reversal_never_reached_the_bank_then_they_match_each_other(): void
    {
        $entry = $this->receive('3,000', '2025-03-05');
        app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $entry->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Entered twice']));

        $this->assertSame(1, app(BankMatcher::class)->autoMatch($this->treasurer, $this->bank));
        $this->assertSame(BankMatch::CANCELLED, BankMatch::query()->sole()->kind);
    }

    #[Test]
    public function when_march_is_reconciled_and_counted_then_it_closes_and_nothing_more_can_be_dated_in_it(): void
    {
        try {
            $this->closeMarch();
            $this->fail('March closed without a reconciliation.');
        } catch (AccountsException $e) {
            $this->assertSame(AccountsException::bankNotReconciled($this->bank->name)->getMessage(), $e->getMessage());
        }

        $this->reconcile('2025-03', '100,000');
        try {
            $this->closeMarch();
            $this->fail('March closed with the treasurer\'s cash not counted.');
        } catch (AccountsException $e) {
            $this->assertStringContainsString('Count Cash – Treasurer', $e->getMessage());
        }
        $this->countTreasurersCash('5,000');
        $this->closeMarch();

        try {
            $this->receive('1,000', '2025-03-20');
            $this->fail('An entry was dated in a closed month.');
        } catch (AccountsException $e) {
            $this->assertArrayHasKey('entered_on', $e->errors());
        }

        // A fee recorded late for March still reaches the books, dated today.
        $member = Member::factory()->approved()->numbered('M-120')->create();
        app(RecordMembershipPaymentInteractor::class)->execute($this->treasurer, $member->id, RecordMembershipPaymentRequest::validateAndCreate([
            'amount' => 2500, 'channel' => 'bank_transfer', 'received_on' => '2025-03-20',
        ]));
        $fee = JournalEntry::query()->where('kind', 'receipt')->sole();
        $this->assertSame('2025-04-10', $fee->entered_on->toDateString());
        $this->assertStringContainsString('after March 2025 was closed', $fee->description);
    }

    #[Test]
    public function when_the_books_change_after_reconciling_then_the_month_must_be_reconciled_again_before_closing(): void
    {
        $this->reconcile('2025-03', '100,000');
        $this->countTreasurersCash('5,000');
        $this->receive('1,000', '2025-03-20');

        $this->expectExceptionObject(AccountsException::reconcileAgain($this->bank->name));
        $this->closeMarch();
    }

    #[Test]
    public function when_a_closed_month_is_signed_off_and_reopened_then_only_the_reviewer_does_it_and_says_why(): void
    {
        $this->reconcile('2025-03', '100,000');
        $this->countTreasurersCash('5,000');
        $this->closeMarch();
        $march = CarbonImmutable::parse('2025-03-01');

        try {
            app(SignOffMonthInteractor::class)->execute($this->reviewer, $march);
            $this->fail('March was signed off before its reconciliation.');
        } catch (AccountsException $e) {
            $this->assertStringContainsString('reconciliation', $e->getMessage());
        }
        $reconciliation = app(BankReconciliations::class)->latest($this->bank, $march);
        app(SignOffReconciliationInteractor::class)->execute($this->reviewer, $reconciliation->id);
        app(SignOffMonthInteractor::class)->execute($this->reviewer, $march);

        try {
            app(ReopenMonthInteractor::class)->execute($this->treasurer, $march, ReasonRequest::from(['reason' => 'Missed a charge']));
            $this->fail('The treasurer reopened a month.');
        } catch (AccountsException $e) {
            $this->assertSame(403, $e->status());
        }
        try {
            app(ReopenMonthInteractor::class)->execute($this->reviewer, $march, new ReasonRequest);
            $this->fail('A month was reopened without a reason.');
        } catch (AccountsException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        app(ReopenMonthInteractor::class)->execute($this->reviewer, $march, ReasonRequest::from(['reason' => 'Missed a charge']));

        $this->receive('1,000', '2025-03-20');
        $this->assertSame(10_100_000, app(Books::class)->balance($this->bank));
    }

    #[Test]
    public function when_cash_counted_is_short_then_the_difference_is_entered_and_someone_else_signs_it_off(): void
    {
        $count = $this->countTreasurersCash('4,750');

        $this->assertSame(-25_000, $count->difference_cents);
        $this->assertSame(475_000, app(Books::class)->balance(LedgerAccount::byCode('cash-treasurer')));
        $this->assertSame(25_000, app(Books::class)->balance(LedgerAccount::byCode('cash-over-short')));
        $this->assertStringContainsString('witnessed by Nimal Silva', $count->entry->description);

        try {
            app(SignOffCashCountInteractor::class)->execute($this->treasurer, $count->id);
            $this->fail('The treasurer signed off their own count.');
        } catch (AccountsException $e) {
            $this->assertSame(403, $e->status());
        }
        // Even someone who is both treasurer and reviewer cannot sign off their own count.
        $both = User::factory()->create();
        $both->assignRole(Role::Treasurer->value, Role::FinanceReviewer->value);
        $theirs = app(RecordCashCountInteractor::class)->execute($both, CashCountRequest::validateAndCreate([
            'account_id' => LedgerAccount::byCode('cash-treasurer')->id, 'counted_on' => '2025-03-31', 'counted' => '4,700', 'witness' => 'Nimal Silva',
        ]));
        try {
            app(SignOffCashCountInteractor::class)->execute($both, $theirs->id);
            $this->fail('Someone signed off their own count.');
        } catch (AccountsException $e) {
            $this->assertSame(AccountsException::cannotSignOwn()->getMessage(), $e->getMessage());
        }

        app(SignOffCashCountInteractor::class)->execute($this->reviewer, $count->id);
        $this->assertFalse($count->fresh()->needsSignOff());

        $agreed = $this->countTreasurersCash('4,700', '2025-04-01');
        $this->assertNull($agreed->journal_entry_id);
    }

    #[Test]
    public function when_a_payment_is_above_the_approval_limit_then_it_waits_and_reaches_the_books_only_once_approved(): void
    {
        config(['accounts.approval_limit' => 50_000]);

        $small = $this->pay('50,000', '2025-04-02');
        $large = $this->pay('75,000', '2025-04-03');

        $this->assertInstanceOf(JournalEntry::class, $small);
        $this->assertInstanceOf(PaymentApproval::class, $large);
        $this->assertSame(10_000_000 - 5_000_000, app(Books::class)->balance($this->bank));

        try {
            app(ApprovePaymentInteractor::class)->execute($this->treasurer, $large->id);
            $this->fail('The treasurer approved a payment.');
        } catch (AccountsException $e) {
            $this->assertSame(403, $e->status());
        }
        $entry = app(ApprovePaymentInteractor::class)->execute($this->reviewer, $large->id);

        $this->assertSame($this->treasurer->id, $entry->entered_by);
        $this->assertTrue($entry->isSignedOff());
        // The bank may go overdrawn (only cash and restricted funds may not): 100,000 less 50,000 and 75,000.
        $this->assertSame(-2_500_000, app(Books::class)->balance($this->bank));
    }

    #[Test]
    public function when_a_payment_is_not_approved_then_it_never_reaches_the_books_and_does_not_hold_up_the_month(): void
    {
        config(['accounts.approval_limit' => 10_000]);
        $waiting = $this->pay('20,000', '2025-03-15');
        $this->reconcile('2025-03', '100,000');
        $this->countTreasurersCash('5,000');

        try {
            $this->closeMarch();
            $this->fail('March closed with a payment waiting.');
        } catch (AccountsException $e) {
            $this->assertSame(AccountsException::paymentsAwaitingApproval()->getMessage(), $e->getMessage());
        }

        try {
            app(RejectPaymentInteractor::class)->execute($this->reviewer, $waiting->id, new ReasonRequest);
            $this->fail('A payment was turned down without a reason.');
        } catch (AccountsException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        app(RejectPaymentInteractor::class)->execute($this->reviewer, $waiting->id, ReasonRequest::from(['reason' => 'No quotation']));
        $this->closeMarch();

        $this->assertSame(10_000_000, app(Books::class)->balance($this->bank));
    }
}
