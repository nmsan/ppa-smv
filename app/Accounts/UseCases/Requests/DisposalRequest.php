<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Equipment the association no longer has: sold, given away, lost or thrown out, with what it fetched. */
#[MapInputName(SnakeCaseMapper::class)]
final class DisposalRequest extends Data
{
    public const HOW = ['sold' => 'Sold', 'given_away' => 'Given away', 'lost' => 'Lost or stolen', 'scrapped' => 'Thrown out'];

    public function __construct(
        public string $disposedOn,
        public string $how,
        public ?string $proceeds = null,
        public ?string $moneyAccountId = null,
        public ?string $note = null,
    ) {}

    public static function rules(): array
    {
        return [
            'disposed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'how' => ['required', Rule::in(array_keys(self::HOW))],
            'proceeds' => ['nullable', 'required_if:how,sold', 'string', 'regex:/^\s*(LKR|Rs\.?)?\s*(0|\d{1,3}(,?\d{3})*)(\.\d{1,2})?\s*$/i'],
            'money_account_id' => ['nullable', 'required_if:how,sold', 'string'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'disposed_on.required' => 'Give the date.',
            'disposed_on.before_or_equal' => 'The date cannot be in the future.',
            'how.required' => 'Say what happened to it.',
            'proceeds.required_if' => 'Give what it was sold for.',
            'proceeds.regex' => 'Enter an amount such as 12,500.',
            'money_account_id.required_if' => 'Choose the account the money went into.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['proceeds', 'money_account_id', 'note']);
    }

    public function disposedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->disposedOn)->startOfDay();
    }

    public function proceedsCents(): int
    {
        return $this->proceeds === null ? 0 : (int) round(((float) str_replace(',', '', (string) preg_replace('/[^\d.,]/', '', $this->proceeds))) * 100);
    }
}
