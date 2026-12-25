<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Responses;

/** A row of a report table: an ordinary line, a heading, a detail under a line, a subtotal or a total. */
final readonly class ReportRow
{
    public const LINE = 'line';

    public const HEADING = 'heading';

    public const DETAIL = 'detail';

    public const SUBTOTAL = 'subtotal';

    public const TOTAL = 'total';

    /** @param  list<string|int|null>  $cells */
    public function __construct(public array $cells, public string $style = self::LINE, public ?string $entryId = null) {}

    /** @param  list<string|int|null>  $cells */
    public static function line(array $cells, ?string $entryId = null): self
    {
        return new self($cells, self::LINE, $entryId);
    }

    public static function heading(string $label, int $width): self
    {
        return new self([$label, ...array_fill(0, $width - 1, null)], self::HEADING);
    }

    /** @param  list<string|int|null>  $cells */
    public static function detail(array $cells): self
    {
        return new self($cells, self::DETAIL);
    }

    /** @param  list<string|int|null>  $cells */
    public static function subtotal(array $cells): self
    {
        return new self($cells, self::SUBTOTAL);
    }

    /** @param  list<string|int|null>  $cells */
    public static function total(array $cells): self
    {
        return new self($cells, self::TOTAL);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['cells' => $this->cells, 'style' => $this->style, 'entry_id' => $this->entryId];
    }
}
