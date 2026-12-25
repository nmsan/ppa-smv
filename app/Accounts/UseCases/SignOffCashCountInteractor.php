<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\CashCount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The finance reviewer accepts a count that did not agree with the books. */
final readonly class SignOffCashCountInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $countId): CashCount
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        $count = CashCount::query()->find($countId) ?? throw AccountsException::countNotFound();
        if ($count->difference_cents === 0) {
            throw AccountsException::nothingToSignOff();
        }
        if ($count->signed_off_at !== null) {
            throw AccountsException::alreadySignedOff();
        }
        if ($count->counted_by === $user->id) {
            throw AccountsException::cannotSignOwn();
        }
        $count->forceFill(['signed_off_at' => CarbonImmutable::now(), 'signed_off_by' => $user->id])->save();

        return $count;
    }
}
