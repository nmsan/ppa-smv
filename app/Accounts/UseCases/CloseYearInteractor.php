<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\FinancialYearRecord;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Closes a financial year once its checks pass. Each fund's result is
 * already in its balance, because every income and spending line names its
 * fund; closing keeps the results as they stood, takes out the year-end
 * adjustments on the first day of the next year, and from then on no month
 * of the year can be reopened.
 */
final readonly class CloseYearInteractor
{
    public function __construct(private AccountsAccess $access, private Years $years, private YearEnd $yearEnd, private Ledger $ledger) {}

    public function execute(User $user, int $startYear): FinancialYearRecord
    {
        $this->access->ensureCanKeepBooks($user);
        $year = $this->years->starting($startYear);
        $first = $this->years->first() ?? throw AccountsException::needsOpening();
        if ($year->startYear < $first->startYear) {
            throw AccountsException::yearBeforeBooks();
        }
        if ($this->yearEnd->isClosed($year)) {
            throw AccountsException::yearAlreadyClosed($year->label());
        }
        foreach ($this->yearEnd->checklist($year) as $check) {
            if (! $check['done']) {
                throw $check['refusal'];
            }
        }

        return DB::transaction(function () use ($user, $year): FinancialYearRecord {
            foreach ($this->yearEnd->adjustments($year)->filter(fn (JournalEntry $e) => ! $e->isReversed()) as $adjustment) {
                $this->ledger->reverse($user, $adjustment, 'year-end adjustment taken out on the first day of the new year', $year->next()->start(), fromSource: true);
            }
            $record = FinancialYearRecord::query()->firstOrNew(['start_year' => $year->startYear]);
            $record->forceFill(['closed_at' => CarbonImmutable::now(), 'closed_by' => $user->id, 'results' => $this->yearEnd->results($year)])->save();

            return $record;
        });
    }
}
