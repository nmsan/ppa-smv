<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The balance printed on the statement at the month end, as the treasurer reads it. */
#[MapInputName(SnakeCaseMapper::class)]
final class ReconciliationRequest extends Data
{
    public function __construct(public string $statementBalance) {}

    public static function rules(): array
    {
        return ['statement_balance' => ['required', 'string', 'regex:/^\s*-?\s*(LKR|Rs\.?)?\s*\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*$/i']];
    }

    public static function messages(): array
    {
        return [
            'statement_balance.required' => 'Give the balance on the statement at the month end.',
            'statement_balance.regex' => 'Enter an amount such as 295,195.00, with a minus if overdrawn.',
        ];
    }

    public function cents(): int
    {
        $typed = trim($this->statementBalance);
        $negative = str_starts_with($typed, '-');

        return ($negative ? -1 : 1) * MoneyInput::parse(ltrim($typed, "- \t"))->cents;
    }
}
