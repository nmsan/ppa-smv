<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\PaymentApproval;
use App\IAM\Entities\Models\User;

/** Payments above the limit waiting for the finance reviewer, and those decided lately. */
final readonly class GetPaymentApprovalsInteractor
{
    public function __construct(private AccountsAccess $access) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $accounts = LedgerAccount::query()->pluck('name', 'id');
        $row = fn (PaymentApproval $a) => [
            'id' => $a->id,
            'entered_on' => $a->entered_on->toDateString(),
            'counterparty' => $a->counterparty,
            'description' => $a->description,
            'amount_cents' => $a->amount_cents,
            'paid_from' => $accounts[$a->payload['money_account_id'] ?? ''] ?? null,
            'cheque_number' => $a->payload['cheque_number'] ?? null,
            'lines' => array_map(fn (array $l) => [
                'account' => $accounts[$l['account_id'] ?? ''] ?? null,
                'amount' => $l['amount'] ?? null,
                'memo' => $l['memo'] ?? null,
            ], $a->payload['lines'] ?? []),
            'has_evidence' => $a->evidence_path !== null,
            'no_evidence_reason' => $a->payload['no_evidence_reason'] ?? null,
            'requested_by' => $a->requester?->name,
            'requested_by_me' => $a->requested_by === $user->id,
            'requested_at' => $a->created_at->toIso8601String(),
            'decision' => $a->decision,
            'decided_by' => $a->decider?->name,
            'reason' => $a->reason,
            'entry_id' => $a->journal_entry_id,
            'entry_number' => $a->entry?->number,
        ];

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user), 'approve' => $this->access->canSignOff($user)],
            'limit_cents' => config('accounts.approval_limit') === null ? null : (int) config('accounts.approval_limit') * 100,
            'waiting' => PaymentApproval::query()->pending()->with('requester:id,name')->oldest()->get()->map($row)->values()->all(),
            'decided' => PaymentApproval::query()->whereNotNull('decided_at')->with(['requester:id,name', 'decider:id,name', 'entry:id,number'])->latest('decided_at')->limit(20)->get()->map($row)->values()->all(),
        ];
    }
}
