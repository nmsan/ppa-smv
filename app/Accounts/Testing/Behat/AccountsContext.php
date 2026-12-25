<?php

declare(strict_types=1);

namespace App\Accounts\Testing\Behat;

use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\AddRestrictedFundInteractor;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Requests\RestrictedFundRequest;
use App\Events\Entities\Models\EventExpense;
use App\Foundation\Testing\Behat\ModuleContext;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;

/**
 * The books as they already are when a scenario starts. Accounts are
 * remembered by their code ({account.bank}, {account.cash-treasurer},
 * {account.donations}); funds by the first word of their name in lower case
 * ({fund.general}, {fund.school}). The opening position is entered by a
 * former treasurer, so whoever is signed in can review it.
 */
final class AccountsContext extends ModuleContext
{
    /**
     * Columns: account (a code from the chart, or "fund:<name>" for money given for a set purpose), amount (rupees).
     *
     * @Given the books were opened on :date with:
     */
    public function theBooksWereOpenedWith(string $date, TableNode $rows): void
    {
        $this->rememberChart();
        $balances = [];
        $funds = [];
        foreach ($rows->getHash() as $row) {
            if (str_starts_with($row['account'], 'fund:')) {
                $fund = $this->restrictedFund(trim(substr($row['account'], 5)));
                $funds[] = ['fund_id' => $fund->id, 'amount' => $row['amount']];
            } else {
                $balances[] = ['account_id' => LedgerAccount::byCode($row['account'])->id, 'amount' => $row['amount']];
            }
        }

        $entry = app(RecordOpeningPositionInteractor::class)->execute($this->formerTreasurer(), OpeningPositionRequest::validateAndCreate([
            'opens_on' => $date,
            'balances' => $balances,
            'funds' => $funds,
        ]));
        $this->pages->remember('entry.opening', $entry->id);
    }

    /** @Given the books have not been opened */
    public function theBooksHaveNotBeenOpened(): void
    {
        $this->rememberChart();
    }

    /**
     * The approval limit (accounts-plan, open question 3), in rupees, for this scenario.
     *
     * @Given payments above :amount need the finance reviewer's approval
     */
    public function paymentsAboveNeedApproval(string $amount): void
    {
        config(['accounts.approval_limit' => intdiv($this->cents($amount), 100)]);
    }

    /** @Given there is a fund for :purpose */
    public function thereIsAFundFor(string $purpose): void
    {
        $this->rememberChart();
        $this->restrictedFund($purpose);
    }

    /**
     * Remembers the entry with this number as {entry.<number>}, e.g. {entry.R2025-0001}.
     *
     * @When I remember entry :number
     */
    public function iRememberEntry(string $number): void
    {
        $entry = JournalEntry::query()->where('number', $number)->first();
        Assert::assertNotNull($entry, "No entry {$number}. Entries: ".JournalEntry::query()->pluck('number')->implode(', '));
        $this->pages->remember("entry.{$number}", $entry->id);
    }

    /**
     * An account by its name or code, or a fund by its name. Amounts in rupees; a minus for an overdrawn account or a fund in deficit.
     *
     * @Then the books should show :name at :amount
     */
    public function theBooksShouldShow(string $name, string $amount): void
    {
        $books = app(Books::class);
        $account = LedgerAccount::query()->where('code', $name)->orWhere('name', $name)->first();
        $fund = $account === null ? Fund::query()->where('name', $name)->first() : null;
        Assert::assertTrue($account !== null || $fund !== null, "No account or fund called \"{$name}\".");

        $actual = $account !== null
            ? ($account->group->isDebitNormal() ? 1 : -1) * $books->balance($account)
            : $books->fundBalance($fund);

        Assert::assertSame($this->cents($amount), $actual, "{$name} is at ".number_format($actual / 100, 2).'.');
    }

    /**
     * Months are closed here without their reconciliations and counts, which phase 3's scenarios cover.
     *
     * @Given every month from :from to :to has been closed
     */
    public function everyMonthHasBeenClosed(string $from, string $to): void
    {
        $by = $this->formerTreasurer();
        for ($month = CarbonImmutable::parse($from.'-01'); $month->lessThanOrEqualTo(CarbonImmutable::parse($to.'-01')); $month = $month->addMonth()) {
            AccountingPeriod::query()->forceCreate(['month' => $month->toDateString(), 'closed_at' => CarbonImmutable::now(), 'closed_by' => $by->id]);
        }
    }

    /**
     * The first amount on the report's line with this label (in the table with this heading, if given), in rupees.
     *
     * @Then the report should show :label at :amount
     * @Then the report should show :label under :heading at :amount
     */
    public function theReportShouldShow(string $label, string $amount, ?string $heading = null): void
    {
        $report = $this->pages->props()['report'] ?? Assert::fail('This page shows no report.');
        foreach ($report['tables'] as $table) {
            if ($heading !== null && $table['heading'] !== $heading) {
                continue;
            }
            foreach ($table['rows'] as $row) {
                if ($row['cells'][0] !== $label) {
                    continue;
                }
                foreach ($table['columns'] as $i => $column) {
                    if ($column['kind'] === 'money') {
                        Assert::assertSame($this->cents($amount), (int) $row['cells'][$i], "{$label} in {$report['title']}");

                        return;
                    }
                }
            }
        }
        Assert::fail("{$report['title']} has no line \"{$label}\"".($heading === null ? '' : " under \"{$heading}\"").'.');
    }

    /**
     * The mapping file as CSV, its first line the column headings. Checking changes nothing.
     *
     * @When I check this mapping:
     */
    public function iCheckThisMapping(PyStringNode $csv): void
    {
        $this->sendMapping($csv, true);
    }

    /** @When I bring in this mapping: */
    public function iBringInThisMapping(PyStringNode $csv): void
    {
        $this->sendMapping($csv, false);
    }

    private function sendMapping(PyStringNode $csv, bool $dryRun): void
    {
        $file = UploadedFile::fake()->createWithContent('mapping.csv', $this->pages->fill($csv->getRaw())."\n");
        $this->pages->send('POST', '/admin/accounts/imports', ['mapping' => $file, 'dry_run' => $dryRun ? '1' : '0']);
    }

    /** @Then there should be :count entries in the books */
    public function thereShouldBeEntries(int $count): void
    {
        Assert::assertSame($count, JournalEntry::query()->count(), 'Entries: '.JournalEntry::query()->pluck('number')->implode(', '));
    }

    /** @Then the event :event should have an expense of :amount from :payee */
    public function theEventShouldHaveAnExpense(string $event, string $amount, string $payee): void
    {
        $expense = EventExpense::query()
            ->whereHas('event', fn ($q) => $q->where('name', $event))
            ->where('payee', $payee)
            ->first();
        Assert::assertNotNull($expense, "No expense from {$payee} on {$event}.");
        Assert::assertSame($this->cents($amount), $expense->amount_cents);
        Assert::assertTrue($expense->isVerified(), 'The expense is not verified.');
        Assert::assertFalse($expense->isVoided(), 'The expense is voided.');
    }

    /** @Then the event :event should have no expenses that count */
    public function theEventShouldHaveNoExpenses(string $event): void
    {
        $counting = EventExpense::query()->whereHas('event', fn ($q) => $q->where('name', $event))->get()->reject->isVoided();
        Assert::assertCount(0, $counting);
    }

    private function rememberChart(): void
    {
        foreach (LedgerAccount::query()->get(['id', 'code']) as $account) {
            $this->pages->remember("account.{$account->code}", $account->id);
        }
        $this->pages->remember('fund.general', Fund::general()->id);
    }

    private function restrictedFund(string $name): Fund
    {
        $fund = Fund::query()->where('name', $name)->first()
            ?? app(AddRestrictedFundInteractor::class)->execute($this->formerTreasurer(), RestrictedFundRequest::validateAndCreate(['name' => $name]));
        $this->pages->remember('fund.'.Str::lower(Str::before($name.' ', ' ')), $fund->id);

        return $fund;
    }

    private function formerTreasurer(): User
    {
        $user = User::query()->where('email', 'former-treasurer@ppa.test')->first()
            ?? User::factory()->create(['name' => 'Former Treasurer', 'email' => 'former-treasurer@ppa.test']);
        $user->assignRole(Role::Treasurer->value);

        return $user;
    }

    private function cents(string $amount): int
    {
        $clean = str_replace([',', ' ', 'Rs.', 'Rs'], '', trim($amount));

        return (int) round((float) $clean * 100);
    }
}
