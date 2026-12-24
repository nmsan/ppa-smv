<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\MonthRequest;
use App\Accounts\UseCases\Responses\BookDocument;
use App\Accounts\UseCases\Responses\DownloadFile;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** A month of one account's book as a PDF, in the same layout as the treasurer's sheet. */
final readonly class ExportCashBookPdfInteractor
{
    public function __construct(private AccountsAccess $access, private CashBook $book, private AccountsPdfRenderer $renderer) {}

    public function execute(User $user, string $accountId, MonthRequest $request): DownloadFile
    {
        $this->access->ensureCanSeeBooks($user);
        $account = LedgerAccount::query()->find($accountId) ?? throw AccountsException::accountNotFound();
        $start = $request->start();
        $book = $this->book->month($account, $start);

        $document = new BookDocument(
            title: $account->name,
            subtitle: ($account->isMoney() ? 'Cash book' : 'Ledger').' · '.$start->format('F Y'),
            inLabel: $account->isMoney() ? 'Received' : 'Debit',
            outLabel: $account->isMoney() ? 'Paid' : 'Credit',
            broughtDownCents: $book['brought_down_cents'],
            rows: array_map(fn (array $r) => [
                'date' => CarbonImmutable::parse($r['entered_on'])->format('j M'),
                'number' => $r['number'],
                'description' => trim($r['description'].($r['counterparty'] ? ' — '.$r['counterparty'] : '')),
                'in_cents' => $r['in_cents'],
                'out_cents' => $r['out_cents'],
                'balance_cents' => $r['balance_cents'],
            ], $book['rows']),
            totalInCents: $book['total_in_cents'],
            totalOutCents: $book['total_out_cents'],
            carriedDownCents: $book['carried_down_cents'],
            preparedBy: $user->name,
            preparedAt: CarbonImmutable::now()->format('j F Y, g:i a'),
        );

        return new DownloadFile(Str::slug($account->name).'-'.$start->format('Y-m').'.pdf', 'application/pdf', $this->renderer->book($document));
    }
}
