<?php

declare(strict_types=1);

namespace App\Accounts\IO\Statements;

use App\Accounts\UseCases\Contracts\SheetReader;
use App\Accounts\UseCases\Exceptions\AccountsException;

final class SpreadsheetSheetReader implements SheetReader
{
    use ReadsSpreadsheets;

    public function rows(string $path, string $fileName): array
    {
        $rows = match (strtolower(pathinfo($fileName, PATHINFO_EXTENSION))) {
            'csv', 'txt' => $this->csvRows($path),
            'xlsx' => $this->xlsxRows($path),
            default => throw $this->unreadable('save the sheet as CSV or Excel (.xlsx).'),
        };
        if ($rows === []) {
            throw $this->unreadable('it is empty.');
        }

        return $rows;
    }

    private function unreadable(string $why): AccountsException
    {
        return AccountsException::unreadableSheet($why);
    }
}
