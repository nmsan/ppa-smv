<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\FinancialYearRecord;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The finance reviewer signs off a closed year; never the person who closed it. */
final readonly class SignOffYearInteractor
{
    public function __construct(private AccountsAccess $access, private Years $years, private YearEnd $yearEnd) {}

    public function execute(User $user, int $startYear): FinancialYearRecord
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        $year = $this->years->starting($startYear);
        $record = $this->yearEnd->record($year);
        if ($record === null || ! $record->isClosed()) {
            throw AccountsException::yearNotClosed($year->label());
        }
        if ($record->signed_off_at !== null) {
            throw AccountsException::alreadySignedOff();
        }
        if ($record->closed_by === $user->id) {
            throw AccountsException::cannotSignOwn();
        }
        $record->forceFill(['signed_off_at' => CarbonImmutable::now(), 'signed_off_by' => $user->id])->save();

        return $record;
    }
}
