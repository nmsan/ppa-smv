<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Contracts;

use App\Accounts\UseCases\StatementRow;

/**
 * Reads the statement the bank gives (a CSV, or an Excel file exported from
 * online banking) into rows. Refuses with AccountsException::unreadableStatement
 * when it cannot make sense of the file.
 */
interface BankStatementReader
{
    /** @return list<StatementRow> */
    public function read(string $path, string $fileName): array;
}
