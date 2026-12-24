<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A balance moved from one fund to another, e.g. an event's surplus into the general fund. No money moves. */
#[MapInputName(SnakeCaseMapper::class)]
final class FundTransferRequest extends Data
{
    public function __construct(
        public string $enteredOn,
        public string $fromFundId,
        public string $toFundId,
        public string $amount,
        public string $reason,
        public bool $closeFromFund = false,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'from_fund_id' => ['required', 'string'],
            'to_fund_id' => ['required', 'string', 'different:from_fund_id'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'reason' => ['required', 'string', 'max:255'],
            'close_from_fund' => ['boolean'],
        ];
    }

    public static function messages(): array
    {
        return [
            'to_fund_id.different' => 'Choose two different funds.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'reason.required' => 'Say why the balance is moved.',
        ];
    }

    public function enteredOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->enteredOn)->startOfDay();
    }

    public function cents(): int
    {
        return MoneyInput::parse($this->amount)->cents;
    }
}
