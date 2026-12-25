<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Responses;

/**
 * A report as tables of rows, so the page, the PDF and the spreadsheet all
 * show the same figures: money cells are cents, dates Y-m-d, the rest text.
 */
final readonly class Report
{
    /**
     * @param  list<ReportTable>  $tables
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $period,
        public array $tables,
        public array $notes = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'period' => $this->period,
            'notes' => $this->notes,
            'tables' => array_map(fn (ReportTable $t) => $t->toArray(), $this->tables),
        ];
    }
}
