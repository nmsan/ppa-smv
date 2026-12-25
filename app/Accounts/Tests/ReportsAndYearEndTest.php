<?php

declare(strict_types=1);

namespace App\Accounts\Tests;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\Entities\Models\FinancialYearRecord;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\IO\Reports\XlsxAccountsSpreadsheetWriter;
use App\Accounts\Testing\FakeAccountsPdfRenderer;
use App\Accounts\Testing\FakeAccountsSpreadsheetWriter;
use App\Accounts\UseCases\AddRestrictedFundInteractor;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\CloseYearInteractor;
use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Contracts\AccountsSpreadsheetWriter;
use App\Accounts\UseCases\DownloadReportInteractor;
use App\Accounts\UseCases\DownloadYearlyAccountsInteractor;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\GetReportInteractor;
use App\Accounts\UseCases\GetYearEndInteractor;
use App\Accounts\UseCases\RecordGiftInKindInteractor;
use App\Accounts\UseCases\RecordLoanInteractor;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\RecordPaymentInteractor;
use App\Accounts\UseCases\RecordReceiptInteractor;
use App\Accounts\UseCases\RecordTransferInteractor;
use App\Accounts\UseCases\RecordYearEndAdjustmentInteractor;
use App\Accounts\UseCases\ReopenMonthInteractor;
use App\Accounts\UseCases\Reports\ReportBook;
use App\Accounts\UseCases\Requests\GiftInKindRequest;
use App\Accounts\UseCases\Requests\LoanRequest;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\Accounts\UseCases\Requests\ReceiptRequest;
use App\Accounts\UseCases\Requests\ReportRequest;
use App\Accounts\UseCases\Requests\RestrictedFundRequest;
use App\Accounts\UseCases\Requests\ReverseEntryRequest;
use App\Accounts\UseCases\Requests\TransferRequest;
use App\Accounts\UseCases\Requests\YearEndAdjustmentRequest;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use App\Accounts\UseCases\ReverseJournalEntryInteractor;
use App\Accounts\UseCases\SignOffYearInteractor;
use App\Accounts\UseCases\WithdrawYearEndAdjustmentInteractor;
use App\Events\Testing\FakeReceiptStore;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use ZipArchive;

/** Phase 5: the reports, the year end and the exports. The financial year runs January to December. */
final class ReportsAndYearEndTest extends TestCase
{
    private User $treasurer;

    private User $reviewer;

    private LedgerAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-02-10 10:00');
        $this->treasurer = User::factory()->create(['name' => 'Tharindu Perera']);
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->reviewer = User::factory()->create(['name' => 'Saman Fernando']);
        $this->reviewer->assignRole(Role::FinanceReviewer->value);
        $this->bank = LedgerAccount::byCode('bank');
        $this->app->instance(ReceiptStore::class, new FakeReceiptStore);

        app(RecordOpeningPositionInteractor::class)->execute($this->treasurer, OpeningPositionRequest::validateAndCreate([
            'opens_on' => '2025-01-01',
            'balances' => [['account_id' => $this->bank->id, 'amount' => '500,000']],
        ]));
    }

    private function id(string $code): string
    {
        return LedgerAccount::byCode($code)->id;
    }

    private function receive(string $on, string $code, string $amount, array $more = []): JournalEntry
    {
        return app(RecordReceiptInteractor::class)->execute($this->treasurer, ReceiptRequest::validateAndCreate([
            'entered_on' => $on, 'money_account_id' => $this->bank->id, 'counterparty' => 'A supporter', 'description' => 'Received',
            'lines' => [['account_id' => $this->id($code), 'amount' => $amount, ...$more]],
        ]));
    }

    private function pay(string $on, string $code, string $amount): JournalEntry
    {
        return app(RecordPaymentInteractor::class)->execute($this->treasurer, PaymentRequest::validateAndCreate([
            'entered_on' => $on, 'money_account_id' => $this->bank->id, 'counterparty' => 'Kasun Printers', 'description' => 'Paid',
            'lines' => [['account_id' => $this->id($code), 'amount' => $amount]], 'no_evidence_reason' => 'Bill to follow',
        ]));
    }

    private function report(string $key, array $filters = ['year' => '2025']): Report
    {
        return app(ReportBook::class)->make($key, ReportRequest::validateAndCreate($filters));
    }

    /** @return array<string, list<string|int|null>> the rows of a table, by their first cell */
    private function rows(Report $report, ?string $heading): array
    {
        foreach ($report->tables as $table) {
            if ($table->heading === $heading) {
                $rows = [];
                foreach ($table->rows as $row) {
                    $rows[(string) $row->cells[0]] = array_slice($row->cells, 1);
                }

                return $rows;
            }
        }
        $this->fail("No table headed {$heading}.");
    }

    private function closeMonthsTo(string $last): void
    {
        for ($m = CarbonImmutable::parse('2025-01-01'); $m->lessThanOrEqualTo(CarbonImmutable::parse($last)); $m = $m->addMonth()) {
            AccountingPeriod::query()->forceCreate(['month' => $m->toDateString(), 'closed_at' => CarbonImmutable::now(), 'closed_by' => $this->treasurer->id]);
        }
    }

    private function refusal(callable $act): AccountsException
    {
        try {
            $act();
        } catch (AccountsException $e) {
            return $e;
        }
        $this->fail('Expected a refusal.');
    }

    #[Test]
    public function when_money_moves_then_receipts_and_payments_count_only_money_in_and_out(): void
    {
        $this->receive('2025-02-01', 'donations', '50,000');
        $returned = $this->receive('2025-02-02', 'donations', '2,000');
        CarbonImmutable::setTestNow('2025-02-05 10:00');  // a reversal is dated the day it is made
        app(ReverseJournalEntryInteractor::class)->execute($this->treasurer, $returned->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Cheque returned']));
        CarbonImmutable::setTestNow('2026-02-10 10:00');
        $this->pay('2025-03-01', 'printing', '10,000');
        app(RecordTransferInteractor::class)->execute($this->treasurer, TransferRequest::validateAndCreate([
            'entered_on' => '2025-03-02', 'from_account_id' => $this->bank->id, 'to_account_id' => $this->id('cash-treasurer'), 'amount' => '5,000', 'description' => 'Float',
        ]));
        app(RecordGiftInKindInteractor::class)->execute($this->treasurer, GiftInKindRequest::validateAndCreate([
            'received_on' => '2025-03-03', 'description' => '12 trophies', 'account_id' => $this->id('prizes'), 'value' => '45,000', 'giver' => 'Lanka Trophies',
        ]));

        $report = $this->report('receipts-and-payments');

        $this->assertSame(['Donations' => [5_000_000], 'Total receipts' => [5_000_000]], $this->rows($report, 'Receipts'));
        $this->assertSame(['Printing & stationery' => [1_000_000], 'Total payments' => [1_000_000]], $this->rows($report, 'Payments'));
        $this->assertSame([50_000_000], $this->rows($report, 'Money at the start')['Total at the start']);
        $this->assertSame([54_000_000], $this->rows($report, 'Money at the end')['Total at the end']);
    }

    #[Test]
    public function when_income_and_expenditure_is_drawn_then_gifts_in_kind_are_apart_and_the_year_before_is_alongside(): void
    {
        $this->receive('2025-02-01', 'donations', '50,000');
        $this->pay('2025-03-01', 'printing', '10,000');
        app(RecordGiftInKindInteractor::class)->execute($this->treasurer, GiftInKindRequest::validateAndCreate([
            'received_on' => '2025-03-03', 'description' => '12 trophies', 'account_id' => $this->id('prizes'), 'value' => '45,000', 'giver' => 'Lanka Trophies',
        ]));
        $this->receive('2026-01-15', 'donations', '20,000');

        $year2026 = $this->report('income-and-expenditure', ['year' => '2026']);
        $main = $this->rows($year2026, 'Income and spending');
        $this->assertSame([2_000_000, 5_000_000], $main['Donations']);
        $this->assertSame([0, 1_000_000], $main['Printing & stationery']);

        $year2025 = $this->report('income-and-expenditure');
        $inKind = $this->rows($year2025, 'Gifts in kind');
        $this->assertSame([4_500_000], $inKind['Sponsorships in kind'], 'no column for 2024, before the books opened');
        $this->assertSame([0], $inKind['Net effect of gifts in kind']);
        $this->assertSame([4_000_000], $this->rows($year2025, null)['Surplus for the year']);
    }

    #[Test]
    public function when_the_balance_sheet_is_drawn_then_what_it_has_less_what_it_owes_equals_the_funds(): void
    {
        $fund = app(AddRestrictedFundInteractor::class)->execute($this->treasurer, RestrictedFundRequest::validateAndCreate(['name' => 'School building']));
        $this->receive('2025-02-01', 'donations', '80,000', ['fund_id' => $fund->id]);
        app(RecordLoanInteractor::class)->execute($this->treasurer, LoanRequest::validateAndCreate([
            'lender' => 'M. Kumara', 'received_on' => '2025-04-01', 'amount' => '100,000', 'money_account_id' => $this->bank->id,
        ]));

        $report = $this->report('balance-sheet');

        $this->assertSame([68_000_000], $this->rows($report, 'What the association has')['Total']);
        $this->assertSame([10_000_000], $this->rows($report, 'What it owes')['M. Kumara']);
        $this->assertSame([58_000_000], $this->rows($report, null)['What it has less what it owes']);
        $funds = $this->rows($report, 'Whose money it is: the funds');
        $this->assertSame([8_000_000], $funds['School building']);
        $this->assertSame([58_000_000], $funds['Total funds']);
    }

    #[Test]
    public function when_fund_statements_are_drawn_then_each_fund_runs_from_its_start_to_its_end(): void
    {
        $this->receive('2025-02-01', 'donations', '50,000');
        $this->pay('2025-03-01', 'printing', '10,000');
        $this->pay('2026-01-20', 'printing', '1,000');

        $rows = $this->rows($this->report('funds', ['year' => '2026']), null);

        $this->assertSame([54_000_000, 0, 100_000, 0, 53_900_000], $rows['General fund']);
        $this->assertSame([50_000_000, 5_000_000, 1_000_000, 0, 54_000_000], $this->rows($this->report('funds'), null)['General fund']);
    }

    #[Test]
    public function when_the_trial_balance_is_for_a_later_year_then_earlier_results_are_in_the_funds_and_it_balances(): void
    {
        $this->receive('2025-02-01', 'donations', '50,000');
        $this->receive('2026-01-15', 'donations', '20,000');

        $rows = $this->rows($this->report('trial-balance', ['year' => '2026']), null);

        $this->assertSame([0, 2_000_000], $rows['Donations']);
        $this->assertSame([0, 55_000_000], $rows['General fund (brought forward and transfers)']);
        $this->assertSame([57_000_000, 57_000_000], $rows['Total']);
    }

    #[Test]
    public function when_a_number_was_handed_out_but_not_kept_then_the_register_shows_the_gap(): void
    {
        $this->receive('2025-02-01', 'donations', '1,000');
        DB::table('journal_sequences')->where(['series' => 'R', 'year' => 2025])->increment('last_number');
        $this->receive('2025-02-02', 'donations', '1,000');

        $numbers = $this->rows($this->report('registers'), 'Numbers used');

        $this->assertSame(['R2025-0001 to R2025-0003', '2', 'R2025-0002'], $numbers['Receipts']);
        $this->assertSame('None', $numbers['Payment vouchers'][2]);
    }

    #[Test]
    public function when_a_bill_is_unpaid_at_the_year_end_then_it_counts_in_that_year_and_is_taken_out_when_the_year_closes(): void
    {
        $adjustment = app(RecordYearEndAdjustmentInteractor::class)->execute($this->treasurer, 2025, YearEndAdjustmentRequest::validateAndCreate([
            'type' => 'bill_owed', 'account_id' => $this->id('sound-lights'), 'amount' => '25,000', 'description' => 'Sound for the December dinner', 'counterparty' => 'Ravi Sounds',
        ]));

        $this->assertSame('2025-12-31', $adjustment->entered_on->toDateString());
        $this->assertSame('J2025-0002', $adjustment->number);
        $this->assertSame([2_500_000], $this->rows($this->report('income-and-expenditure'), 'Year-end adjustments')['Sound & lights']);
        $this->assertSame([2_500_000], $this->rows($this->report('balance-sheet'), 'What it owes')['Bills owed']);

        $this->assertSame('A year-end adjustment is withdrawn on the Year end page, so it is cancelled within its own year.', $this->refusal(fn () => app(ReverseJournalEntryInteractor::class)
            ->execute($this->treasurer, $adjustment->id, ReverseEntryRequest::validateAndCreate(['reason' => 'Mistake'])))->getMessage());

        $this->closeMonthsTo('2025-12-01');
        app(CloseYearInteractor::class)->execute($this->treasurer, 2025);

        $takenOut = $adjustment->refresh()->reversal;
        $this->assertSame('2026-01-01', $takenOut->entered_on->toDateString());
        $this->pay('2026-01-20', 'sound-lights', '25,000');

        $year2026 = $this->report('income-and-expenditure', ['year' => '2026']);
        $this->assertSame([2_500_000, 0], $this->rows($year2026, 'Income and spending')['Sound & lights']);
        $this->assertSame([-2_500_000, 2_500_000], $this->rows($year2026, 'Year-end adjustments')['Sound & lights']);
        $this->assertSame([0, -2_500_000], $this->rows($year2026, null)['Surplus for the year']);
    }

    #[Test]
    public function when_a_year_end_adjustment_is_withdrawn_then_it_never_counted_in_its_year(): void
    {
        $adjustment = app(RecordYearEndAdjustmentInteractor::class)->execute($this->treasurer, 2025, YearEndAdjustmentRequest::validateAndCreate([
            'type' => 'owed_to_us', 'account_id' => $this->id('interest'), 'amount' => '3,000', 'description' => 'Interest for December',
        ]));

        $withdrawal = app(WithdrawYearEndAdjustmentInteractor::class)->execute($this->treasurer, $adjustment->id, ReasonRequest::validateAndCreate(['reason' => 'Already credited']));

        $this->assertSame('2025-12-31', $withdrawal->entered_on->toDateString());
        $this->assertSame(0, app(Books::class)->balance(LedgerAccount::byCode('owed-to-us')));
        $this->assertSame('That year-end adjustment has already been withdrawn.', $this->refusal(fn () => app(WithdrawYearEndAdjustmentInteractor::class)
            ->execute($this->treasurer, $adjustment->id, ReasonRequest::validateAndCreate(['reason' => 'Again'])))->getMessage());
    }

    #[Test]
    public function when_a_year_is_closed_then_only_once_its_checks_pass_and_its_months_stay_closed(): void
    {
        $this->assertSame('The 2026 financial year has not ended yet.', $this->refusal(fn () => app(CloseYearInteractor::class)->execute($this->treasurer, 2026))->getMessage());

        $this->closeMonthsTo('2025-10-01');
        $this->assertSame('Close every month of the year first. Still open: November 2025, December 2025.',
            $this->refusal(fn () => app(CloseYearInteractor::class)->execute($this->treasurer, 2025))->getMessage());

        AccountingPeriod::query()->forceCreate(['month' => '2025-11-01', 'closed_at' => CarbonImmutable::now(), 'closed_by' => $this->treasurer->id]);
        AccountingPeriod::query()->forceCreate(['month' => '2025-12-01', 'closed_at' => CarbonImmutable::now(), 'closed_by' => $this->treasurer->id]);
        $this->receive('2026-01-05', 'donations', '1,000');
        $record = app(CloseYearInteractor::class)->execute($this->treasurer, 2025);

        $this->assertTrue($record->isClosed());
        $this->assertSame('The 2025 financial year is closed, so its months stay closed. Correct it in the year that is open.',
            $this->refusal(fn () => app(ReopenMonthInteractor::class)->execute($this->reviewer, CarbonImmutable::parse('2025-12-01'), ReasonRequest::validateAndCreate(['reason' => 'Late bill'])))->getMessage());
        $this->assertSame('The 2025 financial year is already closed.', $this->refusal(fn () => app(RecordYearEndAdjustmentInteractor::class)->execute($this->treasurer, 2025,
            YearEndAdjustmentRequest::validateAndCreate(['type' => 'bill_owed', 'account_id' => $this->id('venue'), 'amount' => '1,000', 'description' => 'Hall'])))->getMessage());
    }

    #[Test]
    public function when_money_is_still_to_be_placed_then_the_year_cannot_close(): void
    {
        $this->closeMonthsTo('2025-12-01');
        $unplaced = LedgerAccount::byCode('to-be-placed');
        JournalEntry::query()->create(['number' => 'J2025-0900', 'kind' => EntryKind::Adjustment, 'entered_on' => '2025-06-01', 'description' => 'Backfill'])
            ->lines()->createMany([
                ['ledger_account_id' => $unplaced->id, 'amount_cents' => 100_000, 'position' => 0],
                ['ledger_account_id' => $this->id('donations'), 'fund_id' => Fund::general()->id, 'amount_cents' => -100_000, 'position' => 1],
            ]);

        $this->assertSame('Money is still in To be placed at the year end. Move it to where it really is first.',
            $this->refusal(fn () => app(CloseYearInteractor::class)->execute($this->treasurer, 2025))->getMessage());
    }

    #[Test]
    public function when_a_year_is_signed_off_then_by_the_reviewer_and_never_by_who_closed_it(): void
    {
        $this->closeMonthsTo('2025-12-01');
        $this->reviewer->assignRole(Role::Treasurer->value);
        app(CloseYearInteractor::class)->execute($this->reviewer, 2025);

        $this->assertSame('Someone else must sign this off: nobody signs off their own work.', $this->refusal(fn () => app(SignOffYearInteractor::class)->execute($this->reviewer, 2025))->getMessage());
        $this->assertSame('Only the finance reviewer can sign this off.', $this->refusal(fn () => app(SignOffYearInteractor::class)->execute($this->treasurer, 2025))->getMessage());

        $other = User::factory()->create();
        $other->assignRole(Role::FinanceReviewer->value);
        app(SignOffYearInteractor::class)->execute($other, 2025);

        $this->assertNotNull(FinancialYearRecord::query()->findOrFail(2025)->signed_off_at);
        $page = app(GetYearEndInteractor::class)->execute($this->treasurer, 2025);
        $this->assertSame($other->name, $page['status']['signed_off_by']);
        $this->assertFalse($page['can']['close']);
    }

    #[Test]
    public function when_a_committee_member_opens_the_reports_then_they_read_the_statements_but_not_the_ledger(): void
    {
        $member = User::factory()->create();
        $member->assignRole(Role::CommitteeMember->value);

        $page = app(GetReportInteractor::class)->execute($member, 'balance-sheet', ReportRequest::validateAndCreate(['year' => '2025']));

        $this->assertSame('Balance sheet', $page['report']['title']);
        $this->assertNotContains('ledger', array_column($page['reports'], 'key'));
        $this->assertSame(403, $this->refusal(fn () => app(GetReportInteractor::class)->execute($member, 'ledger', ReportRequest::validateAndCreate([])))->status());
        $this->get(route('admin.accounts.reports.show', 'balance-sheet'))->assertRedirect();
        $this->actingAs($member)->get(route('admin.accounts.reports.show', ['report' => 'income-and-expenditure', 'year' => '2025']))->assertOk();
        $this->actingAs($member)->get(route('admin.accounts.index'))->assertForbidden();
    }

    #[Test]
    public function when_reports_are_downloaded_then_the_pdf_and_the_workbook_hold_the_same_reports(): void
    {
        $pdfs = new FakeAccountsPdfRenderer;
        $sheets = new FakeAccountsSpreadsheetWriter;
        $this->app->instance(AccountsPdfRenderer::class, $pdfs);
        $this->app->instance(AccountsSpreadsheetWriter::class, $sheets);

        $file = app(DownloadYearlyAccountsInteractor::class)->execute($this->treasurer, 2025, 'pdf');
        $this->assertSame('draft-accounts-2025.pdf', $file->filename);
        $this->assertSame(['Accounting policies', 'Receipts and payments', 'Income and expenditure', 'Balance sheet', 'Fund statements'], array_map(fn (Report $r) => $r->title, $pdfs->reports));

        $file = app(DownloadReportInteractor::class)->execute($this->treasurer, 'trial-balance', 'xlsx', ReportRequest::validateAndCreate(['year' => '2025']));
        $this->assertSame('trial-balance-year-ended-31-december-2025.xlsx', $file->filename);
        $this->assertSame('Trial balance', $sheets->reports[0]->title);
    }

    #[Test]
    public function when_a_workbook_is_written_then_it_opens_with_one_sheet_per_report_and_money_in_rupees(): void
    {
        $report = new Report('test', 'Receipts & payments', '2025', [
            ReportTable::of('Receipts', ['' => ReportTable::TEXT, 'Rs.' => ReportTable::MONEY, 'On' => ReportTable::DATE], [
                ReportRow::line(['Donations <school>', 5_000_050, '2025-02-01']),
                ReportRow::total(['Total', 5_000_050, null]),
            ]),
        ]);
        $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        file_put_contents($path, (new XlsxAccountsSpreadsheetWriter)->reports($report, $report));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertStringContainsString('name="Receipts &amp; payments 2"', (string) $zip->getFromName('xl/workbook.xml'));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Donations &lt;school&gt;', $sheet);
        $this->assertStringContainsString('<v>50000.5</v>', $sheet);
        $this->assertStringContainsString('<v>45689</v>', $sheet);
        $zip->close();
        unlink($path);
    }
}
