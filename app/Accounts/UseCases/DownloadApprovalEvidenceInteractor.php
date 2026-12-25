<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\IAM\Entities\Models\User;

/** The bill behind a payment waiting for approval, so the reviewer sees what they approve. */
final readonly class DownloadApprovalEvidenceInteractor
{
    public function __construct(private AccountsAccess $access, private ReceiptStore $receipts) {}

    public function execute(User $user, string $approvalId): DownloadFile
    {
        $this->access->ensureCanSeeBooks($user);
        $approval = PaymentApproval::query()->find($approvalId) ?? throw AccountsException::approvalNotFound();
        if ($approval->evidence_path === null) {
            throw AccountsException::noEvidence();
        }
        $extension = pathinfo($approval->evidence_path, PATHINFO_EXTENSION) ?: 'bin';

        return new DownloadFile("payment-bill.{$extension}", $this->receipts->mimeType($approval->evidence_path), $this->receipts->read($approval->evidence_path));
    }
}
