<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Contracts;

/**
 * Reads a sheet saved as CSV, or the first sheet of an Excel (.xlsx) file,
 * into rows of text. Refuses with AccountsException::unreadableSheet when it
 * cannot open the file.
 */
interface SheetReader
{
    /** @return list<list<string>> */
    public function rows(string $path, string $fileName): array;
}
