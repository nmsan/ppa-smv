<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Where the books start: on the start date, what each money account held
 * (the bank agreed to the statement, cash counted), what was owed to and by
 * the association, and what each restricted fund still had. The rest is the
 * general fund.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OpeningPositionRequest extends Data
{
    /**
     * @param  list<array{account_id: string, amount: ?string}>  $balances
     * @param  list<array{fund_id: string, amount: ?string}>  $funds
     */
    public function __construct(
        public string $opensOn,
        public array $balances = [],
        public array $funds = [],
    ) {}

    public static function rules(): array
    {
        return [
            'opens_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'balances' => ['array', 'max:50'],
            'balances.*.account_id' => ['required', 'string', 'distinct'],
            'balances.*.amount' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
            'funds' => ['array', 'max:50'],
            'funds.*.fund_id' => ['required', 'string', 'distinct'],
            'funds.*.amount' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
        ];
    }

    public static function messages(): array
    {
        return [
            'opens_on.required' => 'Give the date the books start.',
            'opens_on.before_or_equal' => 'The books cannot start in the future.',
            'balances.*.amount.regex' => 'Enter amounts such as 45,000.',
            'funds.*.amount.regex' => 'Enter amounts such as 45,000.',
        ];
    }

    public function opensOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->opensOn)->startOfDay();
    }

    public static function cents(?string $typed): int
    {
        return $typed === null || trim($typed) === '' ? 0 : MoneyInput::parse($typed)->cents;
    }
}
