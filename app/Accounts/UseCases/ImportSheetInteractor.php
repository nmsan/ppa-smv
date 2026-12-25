<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\LedgerImport;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Contracts\SheetReader;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Import\ImportPlan;
use App\Accounts\UseCases\Import\Mapping;
use App\Accounts\UseCases\Import\PlannedEntry;
use App\Accounts\UseCases\Import\SheetValues;
use App\Accounts\UseCases\Requests\ImportSheetRequest;
use App\Accounts\UseCases\Responses\ImportResult;
use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Brings the checked mapping file into the books. Every entry goes through
 * the Ledger, so the same rules hold as for one typed in: it balances, cash
 * never goes negative, no month is closed. A dry run does all of it and then
 * undoes it, so the treasurer sees the entries, the trial balance and the
 * balances reached, and agrees them to the bank statement first. The sheet's
 * own reference stays on each entry; the entries are numbered in date order
 * as the books number them.
 */
final readonly class ImportSheetInteractor
{
    public function __construct(private AccountsAccess $access, private SheetReader $sheets, private Ledger $ledger, private Books $books, private OwnBalances $balances) {}

    public function execute(User $user, ImportSheetRequest $request): ImportResult
    {
        $this->access->ensureCanKeepBooks($user);
        $opening = $this->books->opening() ?? throw AccountsException::needsOpening();
        $file = $request->mapping;
        $hash = (string) hash_file('sha256', (string) $file->getRealPath());
        if (! $request->dryRun && LedgerImport::query()->where('file_hash', $hash)->exists()) {
            return new ImportResult(false, ['This mapping file has been brought in already.']);
        }

        $sheet = $this->sheets->rows((string) $file->getRealPath(), $file->getClientOriginalName());
        $missing = Mapping::missingColumns($sheet);
        if ($missing !== []) {
            return new ImportResult($request->dryRun, ['The mapping file has no '.implode(', ', $missing).' column. Start from a drafted mapping.']);
        }
        [$events, $eventErrors] = $this->events($request);

        DB::beginTransaction();
        try {
            $created = $this->createEvents($user, $events);
            $plan = new ImportPlan(Mapping::read($sheet), $opening->entered_on, array_column($events, 'name'));
            if (! $plan->ok() || $eventErrors !== [] || $plan->entries === []) {
                DB::rollBack();

                return new ImportResult($request->dryRun, [...$eventErrors, ...$plan->errors, ...($plan->entries === [] && $plan->ok() ? ['The mapping file has nothing to bring in.'] : [])]);
            }

            $import = LedgerImport::query()->create([
                'file_name' => $file->getClientOriginalName(), 'file_hash' => $hash, 'entry_count' => 0,
                'first_date' => $plan->entries[0]->date, 'last_date' => end($plan->entries)->date, 'imported_by' => $user->id,
            ]);
            [$made, $errors] = $this->post($user, $plan, $import, $created);
            if ($errors !== []) {
                DB::rollBack();

                return new ImportResult($request->dryRun, $errors);
            }
            $import->forceFill(['entry_count' => count($made)])->save();

            $asOf = end($plan->entries)->date;
            $result = new ImportResult($request->dryRun, [], $made, array_keys($created), $this->trialBalance(), $this->moneyBalances($asOf),
                $request->dryRun ? null : $import->id, $asOf->toDateString());
            $request->dryRun ? DB::rollBack() : DB::commit();

            return $result;
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * @param  array<string, Event>  $events
     * @return array{0: list<array{ref: string, number: string, date: string, kind: string, description: string, banked_cents: int}>, 1: list<string>}
     */
    private function post(User $user, ImportPlan $plan, LedgerImport $import, array $events): array
    {
        $posted = [];
        $made = [];
        foreach ($plan->entries as $planned) {
            try {
                $entry = $planned->reverses !== null
                    ? $this->reverse($user, $planned, $posted, $import)
                    : $this->ledger->post($user, $this->draft($user, $planned, $import, $events));
                $this->ensureOwnBalancesHold($planned);
            } catch (AccountsException $e) {
                return [[], ["Line {$planned->line} ({$planned->ref}): ".$this->message($e)]];
            }
            $posted[$planned->ref] = $entry;
            $made[] = ['ref' => $planned->ref, 'number' => $entry->number, 'date' => $planned->date->toDateString(), 'kind' => $planned->kind->label(),
                'description' => $planned->description, 'banked_cents' => $planned->banked];
        }

        return [$made, []];
    }

    /** @param  array<string, Event>  $events */
    private function draft(User $user, PlannedEntry $planned, LedgerImport $import, array $events): EntryDraft
    {
        $lines = [new DraftLine($planned->moneyAccount, $planned->banked, null, null)];
        foreach ($planned->lines as $line) {
            $fund = $line['fund'] ?? ($line['eventName'] !== null ? Fund::forEvent($events[$line['eventName']]) : null);
            $lines[] = new DraftLine($line['account'], -$line['cents'], $fund, $line['memo'], $this->record($user, $line['account'], $line['party'], $planned));
        }

        return new EntryDraft(
            kind: $planned->kind,
            enteredOn: $planned->date,
            description: $planned->description,
            lines: $lines,
            counterparty: $planned->counterparty,
            reference: $planned->ref,
            chequeNumber: $planned->cheque,
            noEvidenceReason: $planned->banked < 0 ? "Brought in from the spreadsheet ({$planned->ref})" : null,
            importId: $import->id,
        );
    }

    /** @param  array<string, JournalEntry>  $posted */
    private function reverse(User $user, PlannedEntry $planned, array $posted, LedgerImport $import): JournalEntry
    {
        $original = $posted[(string) $planned->reverses] ?? throw AccountsException::importReversalFirst((string) $planned->reverses);

        return $this->ledger->reverse($user, $original, "reversed by the bank ({$planned->ref})", $planned->date, fromSource: true, importId: $import->id);
    }

    /** The loan or advance a line belongs to, found by name, or made on its first movement. */
    private function record(User $user, LedgerAccount $account, ?string $party, PlannedEntry $planned): Loan|SupplierAdvance|null
    {
        if ($party === null) {
            return null;
        }

        return match ($account->code) {
            Loan::accountCode() => Loan::query()->where('lender', $party)->first()
                ?? Loan::query()->create(['lender' => $party, 'received_on' => $planned->date, 'in_opening_cents' => 0, 'terms' => "Brought in from the spreadsheet ({$planned->ref})", 'recorded_by' => $user->id]),
            SupplierAdvance::accountCode() => SupplierAdvance::query()->where('supplier', $party)->first()
                ?? SupplierAdvance::query()->create(['supplier' => $party, 'description' => $planned->description, 'in_opening_cents' => 0, 'recorded_by' => $user->id]),
            default => null,
        };
    }

    /** More cannot be repaid to a lender than they lent, nor more set against an advance than was paid. */
    private function ensureOwnBalancesHold(PlannedEntry $planned): void
    {
        foreach ($planned->lines as $line) {
            if ($line['party'] === null) {
                continue;
            }
            $record = $line['account']->code === Loan::accountCode()
                ? Loan::query()->where('lender', $line['party'])->first()
                : SupplierAdvance::query()->where('supplier', $line['party'])->first();
            if ($record !== null && $this->balances->of($record) < 0) {
                throw AccountsException::importOverdrawsRecord($line['party']);
            }
        }
    }

    /**
     * Events named in the events file (name, held_on, venue), to be made as held events where none has that name.
     *
     * @return array{0: list<array{name: string, held_on: CarbonImmutable, venue: ?string}>, 1: list<string>}
     */
    private function events(ImportSheetRequest $request): array
    {
        if ($request->events === null) {
            return [[], []];
        }
        $events = [];
        $errors = [];
        foreach (Mapping::readAny($this->sheets->rows((string) $request->events->getRealPath(), $request->events->getClientOriginalName())) as $row) {
            $name = trim($row['values']['name'] ?? '');
            $date = SheetValues::date($row['values']['held_on'] ?? '');
            if ($name === '' || $date === null) {
                $errors[] = "Events file line {$row['line']}: give the event's name and the date it was held (held_on).";

                continue;
            }
            $events[] = ['name' => $name, 'held_on' => $date, 'venue' => ($row['values']['venue'] ?? '') === '' ? null : $row['values']['venue']];
        }

        return [$events, $errors];
    }

    /**
     * @param  list<array{name: string, held_on: CarbonImmutable, venue: ?string}>  $events
     * @return array<string, Event> by name, only those made now
     */
    private function createEvents(User $user, array $events): array
    {
        $made = [];
        foreach ($events as $e) {
            if (Event::query()->where('name', $e['name'])->exists()) {
                continue;
            }
            $event = Event::plan($e['name'], $e['held_on']->setTime(18, 0), $e['venue'], 'Brought in from the spreadsheet.', null, null, $user);
            $event->status = EventStatus::Held;
            $event->held_at = $e['held_on']->setTime(23, 0);
            $event->save();
            $made[$e['name']] = $event;
        }

        return $made;
    }

    /** @return list<array{name: string, debit_cents: int, credit_cents: int}> */
    private function trialBalance(): array
    {
        return LedgerAccount::query()->orderBy('position')->get()
            ->map(fn (LedgerAccount $a) => ['name' => $a->name, 'cents' => $this->books->balance($a)])
            ->filter(fn (array $r) => $r['cents'] !== 0)
            ->map(fn (array $r) => ['name' => $r['name'], 'debit_cents' => max($r['cents'], 0), 'credit_cents' => max(-$r['cents'], 0)])
            ->values()->all();
    }

    /** @return list<array{name: string, cents: int}> */
    private function moneyBalances(CarbonImmutable $asOf): array
    {
        return LedgerAccount::query()->inGroup(AccountGroup::Money)->get()
            ->map(fn (LedgerAccount $a) => ['name' => $a->name, 'cents' => $this->books->balance($a, $asOf)])
            ->filter(fn (array $r) => $r['cents'] !== 0)->values()->all();
    }

    private function message(AccountsException $e): string
    {
        return implode(' ', array_values($e->errors())) ?: $e->getMessage();
    }
}
