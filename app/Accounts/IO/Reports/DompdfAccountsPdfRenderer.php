<?php

declare(strict_types=1);

namespace App\Accounts\IO\Reports;

use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Responses\BookDocument;
use App\Accounts\UseCases\Responses\ReceiptDocument;
use App\Accounts\UseCases\Responses\Report;
use Barryvdh\DomPDF\Facade\Pdf;

final class DompdfAccountsPdfRenderer implements AccountsPdfRenderer
{
    public function book(BookDocument $book): string
    {
        return Pdf::loadView('pdf.accounts-book', ['b' => $book])->setPaper('a4', 'portrait')->output();
    }

    public function receipt(ReceiptDocument $receipt): string
    {
        return Pdf::loadView('pdf.accounts-receipt', ['r' => $receipt])->setPaper('a5', 'landscape')->output();
    }

    public function reports(string $title, Report ...$reports): string
    {
        // Wide reports (the ledger, the event funds) need the page on its side.
        $wide = array_filter($reports, fn (Report $r) => max(array_map(fn ($t) => count($t->columns), $r->tables) ?: [0]) > 6) !== [];

        return Pdf::loadView('pdf.accounts-report', ['title' => $title, 'reports' => $reports])->setPaper('a4', $wide ? 'landscape' : 'portrait')->output();
    }
}
