<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Contracts\SheetReader;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Import\BankDetailsDraft;
use App\Accounts\UseCases\Import\CashBookDraft;
use App\Accounts\UseCases\Import\Mapping;
use App\Accounts\UseCases\Requests\DraftMappingRequest;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\IAM\Entities\Models\User;

/**
 * Turns an exported tab of the spreadsheet into a first mapping file for
 * the treasurer to check and complete. NICs, phone and account numbers in
 * the sheet's descriptions are left behind here.
 */
final readonly class DraftImportMappingInteractor
{
    public function __construct(private AccountsAccess $access, private SheetReader $sheets, private BankDetailsDraft $bank, private CashBookDraft $cashBook) {}

    public function execute(User $user, DraftMappingRequest $request): DownloadFile
    {
        $this->access->ensureCanKeepBooks($user);
        $sheet = $this->sheets->rows($request->sheet->getRealPath(), $request->sheet->getClientOriginalName());

        if ($request->layout === DraftMappingRequest::BANK_DETAILS) {
            $account = $this->moneyAccount($request->account ?? 'bank');
            $rows = $this->bank->rows($sheet, $request->fromDate(), $account);
            $name = 'mapping-bank';
        } else {
            $account = $this->moneyAccount($request->account ?? 'cash-treasurer');
            $prefix = $request->prefix ?? 'CASH';
            $rows = $this->cashBook->rows($sheet, $request->fromDate(), $account, $prefix);
            $name = 'mapping-'.strtolower($prefix);
        }

        return new DownloadFile("{$name}.csv", 'text/csv', Mapping::csv($rows));
    }

    private function moneyAccount(string $code): string
    {
        $account = LedgerAccount::query()->where('code', $code)->first();
        if ($account === null || ! $account->isMoney()) {
            throw AccountsException::notAMoneyAccount($code);
        }

        return $account->code;
    }
}
