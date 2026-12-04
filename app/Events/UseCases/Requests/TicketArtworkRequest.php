<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * New artwork for the event's tickets, or for one ticket type's ($ticketTypeId).
 * $remove takes it away again, back to the plain design.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class TicketArtworkRequest extends Data
{
    public function __construct(
        public ?UploadedFile $image = null,
        public ?string $ticketTypeId = null,
        public bool $remove = false,
    ) {}

    public static function rules(): array
    {
        return [
            'image' => ['nullable', 'required_unless:remove,1,true', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'ticket_type_id' => ['nullable', 'string'],
            'remove' => ['sometimes', 'boolean'],
        ];
    }

    public static function messages(): array
    {
        return [
            'image.required_unless' => 'Choose a picture for the tickets.',
            'image.image' => 'Choose a picture: JPG, PNG or WebP.',
            'image.mimes' => 'Choose a picture: JPG, PNG or WebP.',
            'image.max' => 'The picture is too large. Use one under 5 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (array_key_exists('ticket_type_id', $properties) && trim((string) $properties['ticket_type_id']) === '') {
            $properties['ticket_type_id'] = null;
        }

        return $properties;
    }
}
