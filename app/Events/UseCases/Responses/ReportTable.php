<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

/** A table to download: a file name, the column headings and the rows, all as text. */
final readonly class ReportTable
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $rows
     */
    public function __construct(public string $filename, public array $headings, public array $rows) {}
}
