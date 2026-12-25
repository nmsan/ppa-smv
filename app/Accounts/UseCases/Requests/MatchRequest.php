<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Statement lines and lines in the books that are the same money. */
#[MapInputName(SnakeCaseMapper::class)]
final class MatchRequest extends Data
{
    /**
     * @param  list<string>  $statementLineIds
     * @param  list<string>  $journalLineIds
     */
    public function __construct(
        public array $statementLineIds = [],
        public array $journalLineIds = [],
    ) {}

    public static function rules(): array
    {
        return [
            'statement_line_ids' => ['array', 'max:50'],
            'statement_line_ids.*' => ['string', 'max:26'],
            'journal_line_ids' => ['array', 'max:50'],
            'journal_line_ids.*' => ['string', 'max:26'],
        ];
    }
}
