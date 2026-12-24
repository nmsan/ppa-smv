<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Contracts;

use App\Accounts\UseCases\Responses\BookDocument;
use App\Accounts\UseCases\Responses\ReceiptDocument;

/** Draws the books' papers as PDFs: a cash book or fund page, and the official receipt. */
interface AccountsPdfRenderer
{
    public function book(BookDocument $book): string;

    public function receipt(ReceiptDocument $receipt): string;
}
