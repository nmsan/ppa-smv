<?php

declare(strict_types=1);

namespace App\Accounts\Testing;

use App\Accounts\UseCases\Contracts\AccountsPdfRenderer;
use App\Accounts\UseCases\Responses\BookDocument;
use App\Accounts\UseCases\Responses\ReceiptDocument;
use App\Accounts\UseCases\Responses\Report;

/** Keeps what would have been drawn, so tests can check what the PDF says without drawing it. */
final class FakeAccountsPdfRenderer implements AccountsPdfRenderer
{
    /** @var list<BookDocument> */
    public array $books = [];

    /** @var list<ReceiptDocument> */
    public array $receipts = [];

    /** @var list<Report> */
    public array $reports = [];

    public function book(BookDocument $book): string
    {
        $this->books[] = $book;

        return '%PDF-fake book '.$book->title;
    }

    public function receipt(ReceiptDocument $receipt): string
    {
        $this->receipts[] = $receipt;

        return '%PDF-fake receipt '.$receipt->number;
    }

    public function reports(string $title, Report ...$reports): string
    {
        array_push($this->reports, ...$reports);

        return '%PDF-fake '.$title;
    }
}
