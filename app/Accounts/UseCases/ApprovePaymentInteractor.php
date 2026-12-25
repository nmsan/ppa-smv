<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\PaymentRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The finance reviewer approves a payment above the limit: it is posted as entered, and signed off by them. */
final readonly class ApprovePaymentInteractor
{
    public function __construct(private AccountsAccess $access, private RecordPaymentInteractor $payments) {}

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

            $entry = $this->payments->post($approval->requester ?? $user, PaymentRequest::from($approval->payload), $approval->evidence_path);
            $now = CarbonImmutable::now();
            $entry->signOff($user, $now);
            $entry->save();
            $approval->forceFill(['decided_at' => $now, 'decided_by' => $user->id, 'decision' => PaymentApproval::APPROVED, 'journal_entry_id' => $entry->id])->save();

            return $entry;
        });
    }
}
