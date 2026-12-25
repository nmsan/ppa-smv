<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What people hold of the association's cash, and for how long. Cash goes out
 * in the order it came in, so whatever a collector holds beyond what they took
 * in the last 14 days has been with them longer than that, and should have
 * been handed over or banked.
 */
final readonly class CashHoldings
{
    public const DAYS = 14;

    public function __construct(private Books $books) {}

    /** Cash held for more than 14 days, in cents. */
    public function heldTooLong(LedgerAccount $account, ?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::now()->startOfDay();
        $since = $today->subDays(self::DAYS);
        $recentIn = (int) JournalLine::query()
            ->where('ledger_account_id', $account->id)->where('amount_cents', '>', 0)
            ->whereHas('entry', fn (Builder $q) => $q->whereDate('entered_on', '>', $since->toDateString()))
            ->sum('amount_cents');

        return max(0, $this->books->balance($account) - $recentIn);
    }

    /** Waiting handovers out of the account: still the holder's, but promised to someone. */
    public function pendingOut(LedgerAccount $account): int
    {
        return (int) CashHandover::query()->pending()->where('from_account_id', $account->id)->sum('amount_cents');
    }

    /**
     * Everyone but the treasurer holding cash for too long, for the treasurer's overview.
     *
     * @return list<array{id: string, name: string, holder: ?string, balance_cents: int, held_too_long_cents: int}>
     */
    public function overdue(): array
    {
        return LedgerAccount::query()->inGroup(AccountGroup::Money)->where('kind', MoneyKind::Cash)
            ->where('code', '!=', 'cash-treasurer')->with('holder:id,name')->get()
            ->map(fn (LedgerAccount $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'holder' => $a->holder?->name,
                'balance_cents' => $this->books->balance($a),
                'held_too_long_cents' => $this->heldTooLong($a),
            ])
            ->filter(fn (array $a) => $a['held_too_long_cents'] > 0)
            ->values()->all();
    }
}
