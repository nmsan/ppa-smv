<?php

declare(strict_types=1);

namespace App\Accounts\IO\Reports;

use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Responses\BookDocument;
use App\Accounts\UseCases\Responses\ReceiptDocument;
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
}
