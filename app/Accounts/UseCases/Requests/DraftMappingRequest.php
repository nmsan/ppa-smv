<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A tab of the spreadsheet, exported, to draw a first mapping from: the Bank
 * Details tab, or an event's cash book (its cash columns go to "account",
 * and its refs start with "prefix", such as E04).
 */
#[MapInputName(SnakeCaseMapper::class)]
final class DraftMappingRequest extends Data
{
    public const BANK_DETAILS = 'bank_details';

    public const CASH_BOOK = 'cash_book';

    public function __construct(
        public UploadedFile $sheet,
        public string $layout,
        public ?string $from = null,
        public ?string $account = null,
        public ?string $prefix = null,
    ) {}

    public static function rules(): array
    {
        return [
            'sheet' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
            'layout' => ['required', Rule::in([self::BANK_DETAILS, self::CASH_BOOK])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'account' => ['nullable', 'string', 'max:60'],
            'prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9-]+$/'],
        ];
    }

    public static function messages(): array
    {
        return [
            'sheet.required' => 'Choose the exported tab.',
            'sheet.mimes' => 'Export the tab as CSV or Excel (.xlsx).',
            'layout.in' => 'Say which tab it is.',
            'prefix.regex' => 'Use letters, numbers and dashes, such as E04.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['from', 'account', 'prefix']);
    }

    public function fromDate(): ?CarbonImmutable
    {
        return $this->from === null ? null : CarbonImmutable::parse($this->from)->startOfDay();
    }
}
