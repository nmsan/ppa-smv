<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Contracts;

use App\Accounts\UseCases\Responses\Report;

/** Writes reports as an Excel workbook, one sheet for each report, so the auditor can work with the figures. */
interface AccountsSpreadsheetWriter
{
    public function reports(Report ...$reports): string;
}
