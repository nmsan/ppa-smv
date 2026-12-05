<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Events\Entities\BudgetKind;
use App\Events\Entities\ExpenseCategory;
use App\Events\Entities\IncomeCategory;
use App\Foundation\Entities\Money;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/** A line of the budget: income or spending, its category, and the amount expected, as typed ("150,000"). */
#[MapInputName(SnakeCaseMapper::class)]
final class BudgetLineRequest extends Data
{
    public function __construct(
        public BudgetKind $kind,
        public string $category,
        public string $amount,
        public ?string $description = null,
    ) {}

    public static function rules(ValidationContext $context): array
    {
        $kind = BudgetKind::tryFrom((string) ($context->payload['kind'] ?? ''));

        return [
            'kind' => ['required', Rule::enum(BudgetKind::class)],
            'category' => ['required', 'string', Rule::in($kind?->categories() ?? array_merge(
                array_column(IncomeCategory::cases(), 'value'),
                array_column(ExpenseCategory::cases(), 'value'),
            ))],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'description' => ['nullable', 'string', 'max:150'],
        ];
    }

    public static function messages(): array
    {
        return [
            'category.in' => 'Choose a category from the list.',
            'amount.required' => 'Give the amount you expect.',
            'amount.regex' => 'Enter an amount such as 150,000.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (is_string($properties['description'] ?? null) && trim($properties['description']) === '') {
            $properties['description'] = null;
        }

        return $properties;
    }

    public function amount(): Money
    {
        return MoneyInput::parse($this->amount);
    }
}
