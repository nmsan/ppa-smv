<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Cash counted, with who watched it counted. */
#[MapInputName(SnakeCaseMapper::class)]
final class CashCountRequest extends Data
{
    public function __construct(
        public string $accountId,
        public string $countedOn,
        public string $counted,
        public string $witness,
        public ?string $note = null,
    ) {}

    public static function rules(): array
    {
        return [
            'account_id' => ['required', 'string', 'max:26'],
            'counted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'counted' => ['required', 'string', 'regex:/^\s*(LKR|Rs\.?)?\s*(0|\d{1,3}(,?\d{3})*)(\.\d{1,2})?\s*$/i'],
            'witness' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'account_id.required' => 'Choose the cash counted.',
            'counted_on.required' => 'Give the date of the count.',
            'counted_on.before_or_equal' => 'The date cannot be in the future.',
            'counted.required' => 'Give the amount counted, 0 if none.',
            'counted.regex' => 'Enter an amount such as 12,500.',
            'witness.required' => 'Say who watched the count.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['note']);
    }

    public function countedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->countedOn)->startOfDay();
    }

    public function cents(): int
    {
        $plain = preg_replace('/[^0-9.]/', '', $this->counted) ?? '0';

        return (float) $plain === 0.0 ? 0 : MoneyInput::parse($this->counted)->cents;
    }
}
