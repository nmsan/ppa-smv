<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The treasurer closes a month, in order, once its bank is reconciled and its cash counted. Nothing can then be dated in it. */
final readonly class CloseMonthInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books, private Periods $periods, private MonthChecklist $checklist) {}

    public function execute(User $user, CarbonImmutable $month): AccountingPeriod
    {
        $this->access->ensureCanKeepBooks($user);
        $month = Periods::monthOf($month);
        $label = Periods::label($month);
        $opening = $this->books->opening() ?? throw AccountsException::needsOpening();
        $first = Periods::monthOf($opening->entered_on);
        if ($month->lessThan($first)) {
            throw AccountsException::monthBeforeBooks();
        }
        if (! $month->endOfMonth()->lessThan(CarbonImmutable::now()->startOfDay())) {
            throw AccountsException::monthNotEnded($label);
        }

        return DB::transaction(function () use ($user, $month, $label, $first): AccountingPeriod {
            $period = $this->periods->find($month);
            if ($period?->isClosed()) {
                throw AccountsException::monthAlreadyClosed($label);
            }
            $previous = $month->subMonthNoOverflow();
            if ($previous->greaterThanOrEqualTo($first) && ! $this->periods->isClosed($previous)) {
                throw AccountsException::earlierMonthOpen(Periods::label($previous));
            }
            foreach ($this->checklist->toClose($month) as $check) {
                if (! $check['done']) {
                    throw $check['refusal'];
                }
            }

            $period ??= new AccountingPeriod(['month' => $month->toDateString()]);
            $period->forceFill(['closed_at' => CarbonImmutable::now(), 'closed_by' => $user->id, 'signed_off_at' => null, 'signed_off_by' => null])->save();

            return $period;
        });
    }
}
