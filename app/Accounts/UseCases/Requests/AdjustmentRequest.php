<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The treasurer's journal for what no other form covers: debits and credits that must balance, with a reason. */
#[MapInputName(SnakeCaseMapper::class)]
final class AdjustmentRequest extends Data
{
    /** @param  list<array{account_id: string, debit?: ?string, credit?: ?string, fund_id?: ?string, event_id?: ?string, memo?: ?string}>  $lines */
    public function __construct(
        public string $enteredOn,
        public string $description,
        public array $lines,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:20'],
            'lines.*.account_id' => ['required', 'string'],
            'lines.*.fund_id' => ['nullable', 'string'],
            'lines.*.event_id' => ['nullable', 'string'],
            'lines.*.debit' => ['nullable', 'required_without:lines.*.credit', 'string', 'regex:'.MoneyInput::PATTERN],
            'lines.*.credit' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
            'lines.*.memo' => ['nullable', 'string', 'max:150'],
        ];
    }

    public static function messages(): array
    {
        return [
            'description.required' => 'Say why the adjustment is made.',
            'lines.min' => 'An adjustment needs at least two lines.',
            'lines.*.debit.required_without' => 'Give each line a debit or a credit.',
            'lines.*.debit.regex' => 'Enter amounts such as 45,000.',
            'lines.*.credit.regex' => 'Enter amounts such as 45,000.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        $properties = Blanks::toNull($properties, []);
        foreach ($properties['lines'] ?? [] as $i => $line) {
            foreach (['debit', 'credit', 'fund_id', 'event_id', 'memo'] as $field) {
                if (isset($line[$field]) && is_string($line[$field]) && trim($line[$field]) === '') {
                    $properties['lines'][$i][$field] = null;
                }
            }
        }

        return $properties;
    }

    public function enteredOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->enteredOn)->startOfDay();
    }
}
