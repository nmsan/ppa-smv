<?php

declare(strict_types=1);

namespace App\Accounts\Testing;

use App\Accounts\UseCases\Contracts\BankStatementReader;
use App\Accounts\UseCases\StatementRow;

/** Hands back the rows a test gives it, whatever file is uploaded. */
final class FakeBankStatementReader implements BankStatementReader
{
    /** @var list<StatementRow> */
    private array $rows = [];

    /** @param  list<StatementRow>  $rows */
    public function willRead(array $rows): void
    {
        $this->rows = $rows;
    }

    public function read(string $path, string $fileName): array
    {
        return $this->rows;
    }
}
