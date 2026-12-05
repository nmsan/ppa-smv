<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

/**
 * What the statement PDF shows: the event, income and expenses against the
 * budget, the result and what is still owed. Amounts in cents.
 */
final readonly class StatementDocument
{
    /**
     * @param  array<string, mixed>  $statement  as EventStatement::for() gives it
     * @param  array<string, int>  $support
     */
    public function __construct(
        public string $event,
        public string $when,
        public ?string $venue,
        public string $status,
        public array $statement,
        public array $support,
        public int $people,
        public int $admitted,
        public string $preparedBy,
        public string $preparedAt,
    ) {}
}
