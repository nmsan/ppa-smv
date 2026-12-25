<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** A payment waiting for approval taken back, by whoever entered it or the treasurer, to enter it again correctly. */
final readonly class WithdrawPaymentInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $approvalId): PaymentApproval
    {
        $approval = PaymentApproval::query()->find($approvalId) ?? throw AccountsException::approvalNotFound();
        if ($approval->requested_by !== $user->id && ! $this->access->canKeepBooks($user)) {
            throw AccountsException::notYourPayment();
        }
        if (! $approval->isPending()) {
            throw AccountsException::approvalDecided();
        }
        $approval->forceFill(['decided_at' => CarbonImmutable::now(), 'decided_by' => $user->id, 'decision' => PaymentApproval::WITHDRAWN])->save();

        return $approval;
    }
}
