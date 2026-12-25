<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\BankStatement;
use App\Accounts\Entities\Models\BankStatementLine;
use App\Accounts\UseCases\Concerns\FindsBank;
use App\Accounts\UseCases\Contracts\BankStatementReader;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\StatementUploadRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes in the bank's statement. Lines already taken in from an earlier,
 * overlapping statement are recognised and left out, as are lines from
 * before the books started; then whatever matches exactly is matched.
 */
final readonly class ImportBankStatementInteractor
{
    use FindsBank;

    public function __construct(
        private AccountsAccess $access,
        private BankStatementReader $reader,
        private Books $books,
        private BankMatcher $matcher,
    ) {}

    /** @return array{statement: BankStatement, matched: int} */
    public function execute(User $user, string $accountId, StatementUploadRequest $request): array
    {
        $this->access->ensureCanKeepBooks($user);
        $bank = $this->bank($accountId);
        $opening = $this->books->opening() ?? throw AccountsException::needsOpening();
        $rows = $this->reader->read((string) $request->file->getRealPath(), $request->file->getClientOriginalName());

        $statement = DB::transaction(function () use ($user, $bank, $opening, $rows, $request): BankStatement {
            $statement = BankStatement::query()->create([
                'ledger_account_id' => $bank->id,
                'file_name' => mb_substr($request->file->getClientOriginalName(), 0, 255),
                'uploaded_by' => $user->id,
            ]);

            $seen = [];
            $added = $already = $before = 0;
            foreach ($rows as $position => $row) {
                if ($row->on->lessThan($opening->entered_on)) {
                    $before++;

                    continue;
                }
                $fingerprint = hash('sha256', implode('|', [
                    $row->on->toDateString(), $row->amountCents, mb_strtolower(trim($row->description)), (string) $row->reference, (string) $row->balanceCents,
                ]));
                // The same line twice in one file is two lines; only those beyond what is already in are added.
                $seen[$fingerprint] = ($seen[$fingerprint] ?? 0) + 1;
                $inAlready = BankStatementLine::query()->where('ledger_account_id', $bank->id)->where('fingerprint', $fingerprint)->count();
                if ($seen[$fingerprint] <= $inAlready) {
                    $already++;

                    continue;
                }
                BankStatementLine::query()->create([
                    'bank_statement_id' => $statement->id,
                    'ledger_account_id' => $bank->id,
                    'line_on' => $row->on->toDateString(),
                    'description' => $row->description,
                    'reference' => $row->reference,
                    'amount_cents' => $row->amountCents,
                    'balance_cents' => $row->balanceCents,
                    'fingerprint' => $fingerprint,
                    'position' => $position,
                ]);
                $added++;
            }

            $days = array_map(fn (StatementRow $r) => $r->on->toDateString(), $rows);
            $statement->forceFill([
                'first_on' => $days === [] ? null : min($days),
                'last_on' => $days === [] ? null : max($days),
                'lines_added' => $added,
                'lines_already_in' => $already,
                'lines_before_books' => $before,
            ])->save();

            return $statement;
        });

        return ['statement' => $statement, 'matched' => $this->matcher->autoMatch($user, $bank)];
    }
}
