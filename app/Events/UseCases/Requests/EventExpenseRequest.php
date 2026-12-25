<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Events\Entities\ExpenseCategory;
use App\Foundation\Entities\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Money an event spent, as entered from a phone: amount, category, who was paid, when, and a photo of the receipt. */
#[MapInputName(SnakeCaseMapper::class)]
final class EventExpenseRequest extends Data
{
    public function __construct(
        public string $amount,
        public ExpenseCategory $category,
        public string $payee,
        public string $spentOn,
        public ?string $description = null,
        public ?UploadedFile $receipt = null,
        /** What paid it, when the treasurer enters it and the books are open; empty means the bank. */
        public ?string $paidFromAccountId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'payee' => ['required', 'string', 'max:120'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
            'paid_from_account_id' => ['nullable', 'string', 'max:40'],
        ];
    }

    public static function messages(): array
    {
        return [
            'amount.required' => 'Give the amount paid.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'category.required' => 'Choose what it was for.',
            'payee.required' => 'Say who was paid.',
            'spent_on.required' => 'Give the date it was paid.',
            'spent_on.before_or_equal' => 'The date cannot be in the future.',
            'receipt.mimes' => 'Attach a photo or a PDF of the receipt.',
            'receipt.max' => 'The receipt is too large. Use one under 10 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['description', 'receipt'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }

        return $properties;
    }

    public function amount(): Money
    {
        return MoneyInput::parse($this->amount);
    }

    public function spentOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->spentOn)->startOfDay();
    }
}
