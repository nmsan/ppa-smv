<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\AccountingPeriod;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The finance reviewer signs off a closed month, after its reconciliations and differing counts. */
final readonly class SignOffMonthInteractor
{
    public function __construct(private AccountsAccess $access, private Periods $periods, private MonthChecklist $checklist) {}

    public function execute(User $user, CarbonImmutable $month): AccountingPeriod
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        $period = $this->periods->find($month);
        if ($period === null || ! $period->isClosed()) {
            throw AccountsException::monthNotClosed(Periods::label($month));
        }
        if ($period->isSignedOff()) {
            throw AccountsException::alreadySignedOff();
        }
        if ($period->closed_by === $user->id) {
            throw AccountsException::cannotSignOwn();
        }
        foreach ($this->checklist->toSignOff($period->month) as $check) {
            if (! $check['done']) {
                throw $check['refusal'];
            }
        }
        $period->forceFill(['signed_off_at' => CarbonImmutable::now(), 'signed_off_by' => $user->id])->save();

        return $period;
    }
}
