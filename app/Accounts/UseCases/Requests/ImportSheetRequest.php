<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The checked mapping file and, if events must be created first, the events
 * file (name, held_on, venue). A dry run posts everything, reports, and then
 * undoes it all.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class ImportSheetRequest extends Data
{
    public function __construct(
        public UploadedFile $mapping,
        public ?UploadedFile $events = null,
        public bool $dryRun = true,
    ) {}

    public static function rules(): array
    {
        return [
            'mapping' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
            'events' => ['nullable', 'file', 'mimes:csv,txt,xlsx', 'max:1024'],
            'dry_run' => ['boolean'],
        ];
    }

    public static function messages(): array
    {
        return [
            'mapping.required' => 'Choose the checked mapping file.',
            'mapping.mimes' => 'Save the mapping as CSV or Excel (.xlsx).',
            'events.mimes' => 'Save the events as CSV or Excel (.xlsx).',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['events']);
    }
}
