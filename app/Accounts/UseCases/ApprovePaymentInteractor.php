<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\EquipmentRequest;
use App\Accounts\UseCases\Requests\MovementRequest;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The finance reviewer approves a payment above the limit: it is posted as entered, and signed off by them. */
final readonly class ApprovePaymentInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private RecordPaymentInteractor $payments,
        private PayAdvanceInteractor $advances,
        private RepayLoanInteractor $loans,
        private AddEquipmentInteractor $equipment,
    ) {}

    public function execute(User $user, string $approvalId): JournalEntry
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }

        return DB::transaction(function () use ($user, $approvalId): JournalEntry {
            $approval = PaymentApproval::query()->with('requester')->lockForUpdate()->find($approvalId) ?? throw AccountsException::approvalNotFound();
            if (! $approval->isPending()) {
                throw AccountsException::approvalDecided();
            }
            if ($approval->requested_by === $user->id) {
                throw AccountsException::cannotApproveOwn();
            }

            $by = $approval->requester ?? $user;
            $entry = match ($approval->purpose) {
                PaymentApproval::FOR_ADVANCE => $this->advances->post($by, SupplierAdvance::query()->find($approval->purpose_id) ?? throw AccountsException::advanceNotFound(),
                    MovementRequest::from($approval->payload), $approval->evidence_path),
                PaymentApproval::FOR_LOAN => $this->loans->post($by, Loan::query()->find($approval->purpose_id) ?? throw AccountsException::loanNotFound(),
                    MovementRequest::from($approval->payload), $approval->evidence_path),
                PaymentApproval::FOR_EQUIPMENT => $this->equipment->post($by, EquipmentRequest::from($approval->payload), $approval->evidence_path),
                default => $this->payments->post($by, PaymentRequest::from($approval->payload), $approval->evidence_path),
            };
            $now = CarbonImmutable::now();
            $entry->signOff($user, $now);
            $entry->save();
            $approval->forceFill(['decided_at' => $now, 'decided_by' => $user->id, 'decision' => PaymentApproval::APPROVED, 'journal_entry_id' => $entry->id])->save();

            return $entry;
        });
    }
}
