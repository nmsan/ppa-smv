<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\BankReconciliation;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The finance reviewer's check of the treasurer's reconciliation. */
final readonly class SignOffReconciliationInteractor
{
    public function __construct(private AccountsAccess $access, private BankReconciliations $reconciliations) {}

    public function execute(User $user, string $reconciliationId): BankReconciliation
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        $reconciliation = BankReconciliation::query()->with('account')->find($reconciliationId) ?? throw AccountsException::reconciliationNotFound();
        if ($reconciliation->signed_off_at !== null) {
            throw AccountsException::alreadySignedOff();
        }
        if ($reconciliation->prepared_by === $user->id) {
            throw AccountsException::cannotSignOwn();
        }
        if (! $this->reconciliations->isCurrent($reconciliation->account, $reconciliation->month)
            || $this->reconciliations->latest($reconciliation->account, $reconciliation->month)?->id !== $reconciliation->id) {
            throw AccountsException::reconcileAgain($reconciliation->account->name);
        }
        $reconciliation->forceFill(['signed_off_at' => CarbonImmutable::now(), 'signed_off_by' => $user->id])->save();

        return $reconciliation;
    }
}
