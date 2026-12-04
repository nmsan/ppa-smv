<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A guest's name for each ticket; a blank name puts the buyer's name back. */
#[MapInputName(SnakeCaseMapper::class)]
final class NameGuestsRequest extends Data
{
    /** @param  list<array{ticket_id: string, name: ?string}>  $names */
    public function __construct(public array $names) {}

    public static function rules(): array
    {
        return [
            'names' => ['required', 'array', 'min:1', 'max:100'],
            'names.*.ticket_id' => ['required', 'string', 'distinct', 'max:30'],
            'names.*.name' => ['nullable', 'string', 'max:150'],
        ];
    }

    public static function messages(): array
    {
        return [
            'names.required' => 'Give at least one guest name.',
            'names.*.name.max' => 'Keep each name under 150 characters.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (isset($properties['names']) && is_array($properties['names'])) {
            $properties['names'] = array_values(array_map(
                fn ($line) => is_array($line) ? $line + ['name' => null] : $line,
                $properties['names'],
            ));
        }

        return $properties;
    }

    /** @return array<string, ?string> ticket id => name */
    public function byTicket(): array
    {
        $names = [];
        foreach ($this->names as $line) {
            $names[(string) $line['ticket_id']] = $line['name'] ?? null;
        }

        return $names;
    }
}
