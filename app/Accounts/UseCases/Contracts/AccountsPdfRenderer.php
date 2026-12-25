<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Contracts;

use App\Accounts\UseCases\Responses\BookDocument;
use App\Accounts\UseCases\Responses\ReceiptDocument;
use App\Accounts\UseCases\Responses\Report;

/** Draws the books' papers as PDFs: a cash book or fund page, the official receipt, and the reports. */
interface AccountsPdfRenderer
{
    public function book(BookDocument $book): string;

    public function receipt(ReceiptDocument $receipt): string;

    /** One report, or the yearly accounts as several reports one after another. */
    public function reports(string $title, Report ...$reports): string;
}
