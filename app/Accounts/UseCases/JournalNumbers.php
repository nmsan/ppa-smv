<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FinancialYear;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Entry numbers: one unbroken series per financial year for receipts (R),
 * payment vouchers (V) and journals (J), e.g. R2025-0142. Taken under a lock
 * inside the posting transaction, so two people saving at once never get
 * the same number, and a number is never reused, even when its entry is reversed.
 */
final class JournalNumbers
{
    public function next(EntryKind $kind, DateTimeInterface $enteredOn): string
    {
        $year = FinancialYear::containing($enteredOn, (int) config('accounts.financial_year_starts', 1))->startYear;
        $series = $kind->series();

        // A deliberate locking operation: the counter row is read and bumped in one transaction.
        $row = DB::table('journal_sequences')->where(['series' => $series, 'year' => $year])->lockForUpdate()->first();
        if ($row === null) {
            DB::table('journal_sequences')->insert(['series' => $series, 'year' => $year, 'last_number' => 1]);
            $number = 1;
        } else {
            $number = (int) $row->last_number + 1;
            DB::table('journal_sequences')->where(['series' => $series, 'year' => $year])->update(['last_number' => $number]);
        }

        return sprintf('%s%d-%04d', $series, $year, $number);
    }
}
