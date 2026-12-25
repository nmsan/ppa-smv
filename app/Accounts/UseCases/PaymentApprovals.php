<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/**
 * Payments above the committee's limit (ACCOUNTS_APPROVAL_LIMIT) wait for
 * the finance reviewer, wherever they are entered: the Pay form, an advance
 * to a supplier, a loan repaid, equipment bought. No limit set, no waiting.
 */
final readonly class PaymentApprovals
{
    public function __construct(private Periods $periods, private ReceiptStore $receipts) {}

    public function needed(int $cents): bool
    {
        $limit = config('accounts.approval_limit');

        return $limit !== null && $cents > (int) $limit * 100;
    }

    /** @param  array<string, mixed>  $payload  the form as sent, less the file, so it can be posted as entered once approved */
    public function request(
        User $user,
        ?string $purpose,
        ?string $purposeId,
        array $payload,
        int $cents,
        CarbonImmutable $enteredOn,
        string $counterparty,
        string $description,
        ?UploadedFile $evidence,
    ): PaymentApproval {
        $this->periods->ensureOpen($enteredOn);

        return PaymentApproval::query()->create([
            'purpose' => $purpose,
            'purpose_id' => $purposeId,
            'payload' => $payload,
            'amount_cents' => $cents,
            'entered_on' => $enteredOn->toDateString(),
            'counterparty' => $counterparty,
            'description' => $description,
            'evidence_path' => $this->store($evidence),
            'requested_by' => $user->id,
        ]);
    }

    public function store(?UploadedFile $evidence): ?string
    {
        return $evidence === null ? null : $this->receipts->store($evidence, 'accounts/evidence');
    }
}
