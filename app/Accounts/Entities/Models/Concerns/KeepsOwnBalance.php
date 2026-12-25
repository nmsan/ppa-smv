<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models\Concerns;

/**
 * A record whose balance is the journal lines that name it (a loan, an
 * advance, a piece of equipment) plus what it held when the books were
 * opened. A reversal names it too, so cancelling an entry restores it.
 */
interface KeepsOwnBalance
{
    /** The code of the one ledger account its lines are in. */
    public static function accountCode(): string;
}
