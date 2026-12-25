<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Responses;

/** One table of a report. Each column is text, money (cents) or a date. */
final readonly class ReportTable
{
    public const TEXT = 'text';

    public const MONEY = 'money';

    public const DATE = 'date';

    /**
     * @param  list<array{label: string, kind: string}>  $columns
     * @param  list<ReportRow>  $rows
     */
    public function __construct(public ?string $heading, public array $columns, public array $rows) {}

    /** @param  array<string, string>  $columns  label => kind */
    public static function of(?string $heading, array $columns, array $rows): self
    {
        $list = [];
        foreach ($columns as $label => $kind) {
            $list[] = ['label' => $label, 'kind' => $kind];
        }

        return new self($heading, $list, array_values($rows));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'heading' => $this->heading,
            'columns' => $this->columns,
            'rows' => array_map(fn (ReportRow $r) => $r->toArray(), $this->rows),
        ];
    }
}
