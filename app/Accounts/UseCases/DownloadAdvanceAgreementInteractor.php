<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\IAM\Entities\Models\User;

/** The agreement or quotation behind what a supplier was agreed to be paid. */
final readonly class DownloadAdvanceAgreementInteractor
{
    public function __construct(private AccountsAccess $access, private ReceiptStore $receipts) {}

    public function execute(User $user, string $advanceId): DownloadFile
    {
        $this->access->ensureCanSeeBooks($user);
        $advance = SupplierAdvance::query()->find($advanceId) ?? throw AccountsException::advanceNotFound();
        if ($advance->evidence_path === null) {
            throw AccountsException::noEvidence();
        }
        $extension = pathinfo($advance->evidence_path, PATHINFO_EXTENSION) ?: 'bin';

        return new DownloadFile("agreement.{$extension}", $this->receipts->mimeType($advance->evidence_path), $this->receipts->read($advance->evidence_path));
    }
}
