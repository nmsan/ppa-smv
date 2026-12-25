<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** Only the finance reviewer reopens a month, the latest closed one, and says why. It is closed again the usual way. */
final readonly class ReopenMonthInteractor
{
    public function __construct(private AccountsAccess $access, private Periods $periods, private YearEnd $yearEnd) {}

    public function execute(User $user, CarbonImmutable $month, ReasonRequest $request): AccountingPeriod
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        $period = $this->periods->find($month);
        if ($period === null || ! $period->isClosed()) {
            throw AccountsException::monthNotClosed(Periods::label($month));
        }
        $this->yearEnd->ensureMonthCanReopen($period->month);
        if ($request->reason === null) {
            throw AccountsException::reopenNeedsReason();
        }
        $last = $this->periods->lastClosed();
        if ($last !== null && $last->id !== $period->id) {
            throw AccountsException::laterMonthClosed(Periods::label($last->month));
        }
        $period->forceFill([
            'closed_at' => null, 'closed_by' => null, 'signed_off_at' => null, 'signed_off_by' => null,
            'reopened_at' => CarbonImmutable::now(), 'reopened_by' => $user->id, 'reopen_reason' => $request->reason,
        ])->save();

        return $period;
    }
}
