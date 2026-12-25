<?php

declare(strict_types=1);

namespace App\Accounts\Tests;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\LedgerImport;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\DraftImportMappingInteractor;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Import\PersonalData;
use App\Accounts\UseCases\ImportSheetInteractor;
use App\Accounts\UseCases\OwnBalances;
use App\Accounts\UseCases\RecordOpeningPositionInteractor;
use App\Accounts\UseCases\Requests\DraftMappingRequest;
use App\Accounts\UseCases\Requests\ImportSheetRequest;
use App\Accounts\UseCases\Requests\OpeningPositionRequest;
use App\Accounts\UseCases\Responses\ImportResult;
use App\Accounts\UseCases\SignOffImportInteractor;
use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Foundation\Testing\TestCase;
use App\IAM\Entities\Models\User;
use App\IAM\Entities\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;

/** Phase 6: bringing in the spreadsheet through a mapping file the treasurer checks. The sheets here are made up, laid out as the real tabs are. */
final class SheetImportTest extends TestCase
{
    private User $treasurer;

    private User $reviewer;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2025-06-10 10:00');
        $this->treasurer = User::factory()->create(['name' => 'Tharindu Perera', 'email' => 'tharindu@ppa.test']);
        $this->treasurer->assignRole(Role::Treasurer->value);
        $this->reviewer = User::factory()->create(['name' => 'Saman Fernando']);
        $this->reviewer->assignRole(Role::FinanceReviewer->value);

        app(RecordOpeningPositionInteractor::class)->execute($this->treasurer, OpeningPositionRequest::validateAndCreate([
            'opens_on' => '2025-02-01',
            'balances' => [
                ['account_id' => LedgerAccount::byCode('bank')->id, 'amount' => '400,000'],
                ['account_id' => LedgerAccount::byCode('cash-treasurer')->id, 'amount' => '5,000'],
            ],
        ]));
    }

    /** @param  list<list<string|int>>  $rows */
    private function file(array $rows, string $name = 'mapping.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet-').'-'.$name;
        $out = fopen($path, 'w');
        foreach ($rows as $row) {
            fputcsv($out, array_map('strval', $row), escape: '');
        }
        fclose($out);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @param  list<array<string, string>>  $rows  by column name */
    private function mapping(array $rows): UploadedFile
    {
        $columns = ['ref', 'date', 'kind', 'money_account', 'account', 'amount', 'banked', 'fund', 'event', 'party', 'counterparty', 'description', 'memo', 'cheque', 'reverses', 'note'];

        return $this->file([$columns, ...array_map(fn (array $r) => array_map(fn (string $c) => $r[$c] ?? '', $columns), $rows)]);
    }

    private function import(UploadedFile $mapping, bool $dryRun = true, ?UploadedFile $events = null): ImportResult
    {
        return app(ImportSheetInteractor::class)->execute($this->treasurer, ImportSheetRequest::validateAndCreate(['mapping' => $mapping, 'events' => $events, 'dry_run' => $dryRun]));
    }

    /** @return list<array<string, string>> */
    private function draft(UploadedFile $sheet, string $layout, array $more = []): array
    {
        $file = app(DraftImportMappingInteractor::class)->execute($this->treasurer, DraftMappingRequest::validateAndCreate(['sheet' => $sheet, 'layout' => $layout, ...$more]));
        $lines = array_map(fn (string $l) => str_getcsv($l, escape: ''), array_filter(explode("\n", $file->contents)));
        $header = array_shift($lines);

        return array_map(fn (array $l) => array_combine($header, $l), $lines);
    }

    /** The festival mapping: a netted ticket sale, online sales less the provider's fee, a shared deposit, and a loan. */
    private function festival(): array
    {
        return [
            ['ref' => '2025-03-R26', 'date' => '2025-03-24', 'money_account' => 'bank', 'account' => 'loans-received', 'amount' => '500,000.00', 'banked' => '500,000.00', 'party' => 'M. Kumara', 'description' => 'Loan for the concert'],
            ['ref' => '2025-04-R07', 'date' => '2025-04-01', 'money_account' => 'bank', 'account' => 'donations', 'amount' => '50,000.00', 'banked' => '65,000.00', 'memo' => 'K. Dias', 'description' => 'Shared deposit'],
            ['ref' => '2025-04-R07', 'account' => 'donations', 'amount' => '15,000.00', 'memo' => 'R. Silva and N. Fonseka'],
            ['ref' => '2025-04-R18', 'date' => '2025-04-02', 'money_account' => 'bank', 'account' => 'tickets', 'amount' => '353,250.00', 'banked' => '53,250.00', 'event' => 'Festival 2025', 'description' => 'Ticket sale'],
            ['ref' => '2025-04-R18', 'account' => 'loans-received', 'amount' => '-300,000.00', 'party' => 'M. Kumara'],
            ['ref' => '2025-04-R19', 'date' => '2025-04-02', 'money_account' => 'bank', 'account' => 'tickets', 'amount' => '50,000.00', 'banked' => '46,000.00', 'event' => 'Festival 2025', 'description' => 'Online sales'],
            ['ref' => '2025-04-R19', 'account' => 'provider-fees', 'amount' => '-4,000.00', 'event' => 'Festival 2025'],
            ['ref' => '2025-04-R20', 'date' => '2025-04-03', 'money_account' => 'bank', 'account' => 'cash-treasurer', 'amount' => '-20,000.00', 'banked' => '-20,000.00', 'cheque' => '12150', 'description' => 'Cash withdrawal'],
        ];
    }

    private function events(): UploadedFile
    {
        return $this->file([['name', 'held_on', 'venue'], ['Festival 2025', '2025-03-29', 'School grounds']], 'events.csv');
    }

    #[Test]
    public function when_the_bank_details_tab_is_drafted_then_direction_comes_from_the_balance_and_only_the_certain_is_filled(): void
    {
        $sheet = $this->file([
            ['PAST PUPILS ASSOCIATION'],
            ['POST DATE', 'EFF DATE', 'SERIAL NUMBER', 'TC', 'DESCRIPTION', 'CREDIT', 'DEBIT', 'BALANCE', 'Our Reference', 'Reason / Details'],
            ['28-Jan-2025', '28-Jan-2025', '', '010', 'CASH DEPOSIT', '', '1,000.00', '401,000.00', '', 'Before the books'],
            ['3-Feb-2025', '3-Feb-2025', '', '034', 'Kamal Silva - 900000001V', '', '25,000.00', '426,000.00', '2025-02-R01', 'Kamal Silva 1995 A/L'],
            ['4-Feb-2025', '4-Feb-2025', '', '094', 'MONTHLY SERVICE CHARGE (N)', '500.00', '', '425,500.00', '2025-02-R02'],
            ['', '6-Feb-2025', '12146', '080', 'CHEQUE', '20,000.00', '', '405,500.00', '2025-02-R03', 'CASH WITHDRAWAL'],
            ['7-Feb-2025', '7-Feb-2025', '', '010', 'CASH DEPOSIT 0770000001', '', '15,000.00', '420,500.00', '2025-02-R04'],
            ['7-Feb-2025', '7-Feb-2025', '', '071', 'CREDIT REVERSAL', '15,000.00', '', '405,500.00', '2025-02-R05'],
            ['', '', '', '', '', '', '', '405,500.00'],
        ], 'Bank Details.csv');

        $rows = $this->draft($sheet, 'bank_details', ['from' => '2025-02-01']);

        $this->assertSame(['2025-02-R01', '2025-02-R02', '2025-02-R03', '2025-02-R04', '2025-02-R05'], array_column($rows, 'ref'));
        $this->assertSame(['25,000.00', '-500.00', '-20,000.00', '15,000.00', '-15,000.00'], array_column($rows, 'banked'));
        $this->assertSame(['', 'bank-charges', 'cash-treasurer', '', ''], array_column($rows, 'account'));
        $this->assertSame('2025-02-06', $rows[2]['date']);
        $this->assertSame('12146', $rows[2]['cheque']);
        $this->assertSame(['reversal', '2025-02-R04'], [$rows[4]['kind'], $rows[4]['reverses']]);
        $this->assertSame('Kamal Silva 1995 A/L', $rows[0]['description']);
        $this->assertStringNotContainsString('900000001', implode(' ', $rows[0]));
        $this->assertStringNotContainsString('0770000001', implode(' ', $rows[3]));
    }

    #[Test]
    public function when_a_cash_book_is_drafted_then_only_its_cash_columns_come_and_cash_moved_from_the_bank_is_skipped(): void
    {
        $sheet = $this->file([
            ['Event 04 - Festival'],
            ['DATE', 'RECEIPTS NO', 'DESCRIPTION', 'CASH', 'BANK', 'DATE', 'VOUCHER NO', 'DESCRIPTION', 'CASH', 'BANK', '', 'Cash in Hand', 'Cash in Bank'],
            ['3-Feb-2025', '208', 'A loan', '', '500,000.00', '', '', '', '', '', '', '', ''],
            ['6-Feb-2025', '', 'CHEQUE - Cash Withdrawal', '20,000.00', '', '6-Feb-2025', '', 'CHEQUE - Cash Withdrawal', '', '20,000.00', '', '20,000.00', ''],
            ['', '', '', '', '', '6-Feb-2025', '2210', 'Projector', '5,000.00', '', '', '15,000.00', ''],
            ['', '', '', '', '', '', '', 'Clips', '1,400.00', '', '', '13,600.00', ''],
            ['8-Feb-2025', '209', 'Gate takings', '12,000.00', '', '', '', '', '', '', '', '25,600.00', ''],
        ], 'Event 04.csv');

        $rows = $this->draft($sheet, 'cash_book', ['prefix' => 'E04']);

        $this->assertSame(['E04-row-4', 'E04-V2210', 'E04-row-6', 'E04-R209'], array_column($rows, 'ref'));
        $this->assertSame(['skip', '', '', ''], array_column($rows, 'kind'));
        $this->assertSame(['20,000.00', '-5,000.00', '-1,400.00', '12,000.00'], array_column($rows, 'banked'));
        $this->assertSame('cash-treasurer', $rows[1]['money_account']);
        $this->assertSame(['2025-02-06', 'Dated from the line above.'], [$rows[2]['date'], $rows[2]['note']]);
    }

    #[Test]
    public function when_the_mapping_is_checked_then_everything_is_shown_and_nothing_is_kept(): void
    {
        $before = JournalEntry::query()->count();

        $result = $this->import($this->mapping($this->festival()), events: $this->events());

        $this->assertTrue($result->ok(), implode("\n", $result->errors));
        $this->assertSame(['2025-03-R26', '2025-04-R07', '2025-04-R18', '2025-04-R19', '2025-04-R20'], array_column($result->entries, 'ref'));
        $this->assertSame(['R2025-0001', 'R2025-0002', 'R2025-0003', 'R2025-0004', 'J2025-0002'], array_column($result->entries, 'number'));
        $this->assertSame(['Festival 2025'], $result->eventsCreated);
        $this->assertContains(['name' => 'Bank – ComBank Madampe', 'cents' => 104_425_000], $result->balances);
        $this->assertSame($before, JournalEntry::query()->count());
        $this->assertSame(0, LedgerImport::query()->count());
        $this->assertFalse(Event::query()->where('name', 'Festival 2025')->exists());
    }

    #[Test]
    public function when_the_mapping_is_wrong_then_every_problem_is_listed_with_its_line(): void
    {
        $result = $this->import($this->mapping([
            ['ref' => 'A', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'tickets', 'amount' => '353,250.00', 'banked' => '53,250.00'],
            ['ref' => 'B', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'membership', 'amount' => '1,000.00', 'banked' => '1,000.00'],
            ['ref' => 'C', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'loans-received', 'amount' => '1,000.00', 'banked' => '1,000.00'],
            ['ref' => 'D', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'donations', 'amount' => '1,000.00', 'banked' => '1,000.00', 'description' => 'Anoma 900000001V'],
            ['ref' => 'E', 'date' => '2025-01-15', 'money_account' => 'bank', 'account' => 'donations', 'amount' => '1,000.00', 'banked' => '1,000.00'],
            ['ref' => 'F', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => '', 'amount' => '1,000.00', 'banked' => '1,000.00'],
        ]));

        $this->assertSame([
            'Line 2 (A): its lines add up to 353,250.00 but 53,250.00 was banked. Gross it up or split it so they agree.',
            'Line 3 (B): there is no account with the code "membership".',
            'Line 4 (C): say who, in "party": the lender for a loan, the supplier for an advance.',
            'Line 5 (D): remove the NIC, phone or account number from description.',
            'Line 6 (E): it is dated before the books were opened on 1 Feb 2025.',
            'Line 7 (F): say which account it is for (a code such as donations, tickets or loans-received).',
        ], $result->errors);
    }

    #[Test]
    public function when_the_mapping_is_brought_in_then_lines_are_grossed_up_loans_followed_and_events_made(): void
    {
        $result = $this->import($this->mapping($this->festival()), dryRun: false, events: $this->events());

        $this->assertTrue($result->ok(), implode("\n", $result->errors));
        $books = app(Books::class);
        $this->assertSame(104_425_000, $books->balance(LedgerAccount::byCode('bank')));
        $this->assertSame(2_500_000, $books->balance(LedgerAccount::byCode('cash-treasurer')));
        $this->assertSame(20_000_000, app(OwnBalances::class)->of(Loan::query()->where('lender', 'M. Kumara')->sole()));

        $event = Event::query()->where('name', 'Festival 2025')->sole();
        $this->assertSame(EventStatus::Held, $event->status);
        $this->assertSame(39_925_000, $books->fundBalance(Fund::forEvent($event)), 'tickets in full, less the provider\'s fee');

        $sale = JournalEntry::query()->where('reference', '2025-04-R18')->sole();
        $this->assertSame(EntryKind::Receipt, $sale->kind);
        $this->assertSame([5_325_000, -35_325_000, 30_000_000], $sale->lines()->orderBy('position')->pluck('amount_cents')->all());
        $import = LedgerImport::query()->sole();
        $this->assertSame([5, 'mapping.csv'], [$import->entry_count, $import->file_name]);
        $this->assertSame(5, JournalEntry::query()->where('import_id', $import->id)->count());
    }

    #[Test]
    public function when_the_same_file_is_brought_in_twice_then_the_second_time_is_refused(): void
    {
        $mapping = $this->mapping([['ref' => 'A', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'donations', 'amount' => '1,000.00', 'banked' => '1,000.00']]);
        $this->import($mapping, dryRun: false);

        $again = $this->import(new UploadedFile($mapping->getRealPath(), 'again.csv', null, null, true), dryRun: false);

        $this->assertSame(['This mapping file has been brought in already.'], $again->errors);
    }

    #[Test]
    public function when_the_bank_reversed_a_line_then_it_is_brought_in_as_a_reversal(): void
    {
        $result = $this->import($this->mapping([
            ['ref' => 'R56', 'date' => '2025-03-28', 'money_account' => 'bank', 'account' => 'tickets', 'amount' => '15,000.00', 'banked' => '15,000.00', 'description' => 'Ticket book 140'],
            ['ref' => 'R57', 'date' => '2025-03-28', 'kind' => 'reversal', 'money_account' => 'bank', 'banked' => '-15,000.00', 'reverses' => 'R56'],
        ]), dryRun: false);

        $this->assertTrue($result->ok(), implode("\n", $result->errors));
        $original = JournalEntry::query()->where('reference', 'R56')->sole();
        $this->assertTrue($original->isReversed());
        $this->assertSame('2025-03-28', $original->reversal->entered_on->toDateString());
        $this->assertSame(40_000_000, app(Books::class)->balance(LedgerAccount::byCode('bank')));
    }

    #[Test]
    public function when_cash_would_go_negative_then_nothing_is_brought_in_and_the_line_is_named(): void
    {
        $result = $this->import($this->mapping([
            ['ref' => 'E04-R1', 'date' => '2025-03-01', 'money_account' => 'cash-treasurer', 'account' => 'donations', 'amount' => '1,000.00', 'banked' => '1,000.00'],
            ['ref' => 'E04-V1', 'date' => '2025-03-02', 'money_account' => 'cash-treasurer', 'account' => 'printing', 'amount' => '-29,977.50', 'banked' => '-29,977.50'],
        ]), dryRun: false);

        $this->assertCount(1, $result->errors);
        $this->assertStringStartsWith('Line 3 (E04-V1): ', $result->errors[0]);
        $this->assertStringContainsString('Cash – Treasurer', $result->errors[0]);
        $this->assertSame(0, LedgerImport::query()->count());
        $this->assertFalse(JournalEntry::query()->where('reference', 'E04-R1')->exists());
    }

    #[Test]
    public function when_an_import_is_signed_off_then_by_the_reviewer_with_all_its_entries_and_never_by_who_brought_it_in(): void
    {
        $this->import($this->mapping([['ref' => 'A', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'donations', 'amount' => '1,000.00', 'banked' => '1,000.00']]), dryRun: false);
        $import = LedgerImport::query()->sole();

        try {
            $this->treasurer->assignRole(Role::FinanceReviewer->value);
            app(SignOffImportInteractor::class)->execute($this->treasurer, $import->id);
            $this->fail('The person who brought it in signed it off.');
        } catch (AccountsException $e) {
            $this->assertSame('Someone else must sign this off: nobody signs off their own work.', $e->getMessage());
        }
        app(SignOffImportInteractor::class)->execute($this->reviewer, $import->id);

        $this->assertNotNull($import->refresh()->signed_off_at);
        $this->assertNotNull(JournalEntry::query()->where('reference', 'A')->sole()->signed_off_at);
    }

    #[Test]
    public function when_the_command_is_run_without_write_then_it_is_a_dry_run(): void
    {
        $mapping = $this->mapping([['ref' => 'A', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'donations', 'amount' => '1,000.00', 'banked' => '1,000.00']]);

        $code = Artisan::call('accounts:import-sheet', ['mapping' => $mapping->getRealPath(), '--by' => 'tharindu@ppa.test']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Dry run: nothing was kept.', Artisan::output());
        $this->assertFalse(JournalEntry::query()->where('reference', 'A')->exists());
    }

    #[Test]
    public function when_the_page_is_used_then_a_check_shows_on_it_and_a_draft_downloads(): void
    {
        $this->actingAs($this->treasurer)->get(route('admin.accounts.imports.index'))->assertOk();

        $this->actingAs($this->treasurer)->post(route('admin.accounts.imports.store'), [
            'mapping' => $this->mapping([['ref' => 'A', 'date' => '2025-03-01', 'money_account' => 'bank', 'account' => 'donations', 'amount' => '1,000.00', 'banked' => '1,000.00']]),
            'dry_run' => '1',
        ])->assertOk()->assertInertia(fn ($page) => $page->component('admin/accounts/imports')->where('check.ok', true)->where('check.entries.0.ref', 'A'));

        $response = $this->actingAs($this->treasurer)->post(route('admin.accounts.imports.draft'), [
            'sheet' => $this->file([['POST DATE', 'EFF DATE', 'DESCRIPTION', 'CREDIT', 'DEBIT', 'BALANCE'], ['3-Feb-2025', '3-Feb-2025', 'CASH DEPOSIT', '', '1,000.00', '401,000.00']], 'bank.csv'),
            'layout' => 'bank_details',
        ]);
        $response->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="mapping-bank.csv"');
        $this->assertStringStartsWith('ref,date,kind,money_account', $response->getContent());
    }

    #[Test]
    public function when_personal_data_is_in_a_description_then_it_is_removed_and_names_stay(): void
    {
        $this->assertSame('Anoma Perera', PersonalData::scrub('Anoma Perera - 900000001V'));
        $this->assertSame('SILVA K P', PersonalData::scrub('1000000001 - SILVA K P'));
        $this->assertSame('Call', PersonalData::scrub('Call 077 000 0001'));
        $this->assertSame('Ticket Sale [912,000.00 + 1,273,000.00]', PersonalData::scrub('Ticket Sale [912,000.00 + 1,273,000.00]'));
        $this->assertNull(PersonalData::scrub('199512345678'));
    }
}
