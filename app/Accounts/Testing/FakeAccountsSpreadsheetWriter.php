<?php

declare(strict_types=1);

namespace App\Accounts\Testing;

use App\Accounts\UseCases\Contracts\AccountsSpreadsheetWriter;
use App\Accounts\UseCases\Responses\Report;

/** Keeps the reports it was given, so tests can check what the workbook holds without writing one. */
final class FakeAccountsSpreadsheetWriter implements AccountsSpreadsheetWriter
{
    /** @var list<Report> */
    public array $reports = [];

    public function reports(Report ...$reports): string
    {
        array_push($this->reports, ...$reports);

        return 'PK-fake '.implode(', ', array_map(fn (Report $r) => $r->title, $reports));
    }
}
