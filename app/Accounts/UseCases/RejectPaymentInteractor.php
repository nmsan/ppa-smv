<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;

/** The finance reviewer turns a payment down, saying why. It never reaches the books. */
final readonly class RejectPaymentInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $approvalId, ReasonRequest $request): PaymentApproval
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        if ($request->reason === null) {
            throw AccountsException::rejectionNeedsReason();
        }
        $approval = PaymentApproval::query()->find($approvalId) ?? throw AccountsException::approvalNotFound();
        if (! $approval->isPending()) {
            throw AccountsException::approvalDecided();
        }
        $approval->forceFill(['decided_at' => CarbonImmutable::now(), 'decided_by' => $user->id, 'decision' => PaymentApproval::REJECTED, 'reason' => $request->reason])->save();

        return $approval;
    }
}
