<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Accounts\Entities\MoneyKind;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Another place the association's money sits: a second bank account, or a person holding cash. */
#[MapInputName(SnakeCaseMapper::class)]
final class MoneyAccountRequest extends Data
{
    public function __construct(
        public string $name,
        public MoneyKind $kind,
        public ?string $details = null,
        public ?int $holderId = null,
        public bool $active = true,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::enum(MoneyKind::class)->except([MoneyKind::Unplaced])],
            'details' => ['nullable', 'string', 'max:150'],
            'holder_id' => ['nullable', 'integer'],
            'active' => ['boolean'],
        ];
    }

    public static function messages(): array
    {
        return [
            'name.required' => 'Give the account a name, e.g. Cash – Nimal (ticket sales).',
            'kind.required' => 'Say whether it is a bank account or cash.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['details', 'holder_id']);
    }
}
