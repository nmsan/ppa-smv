<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Who hears that tickets are on sale: every member with an email or one
 * batch, with a line from the committee. Nothing goes until the person
 * sending has seen how many it will reach and confirmed.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class AnnounceEventRequest extends Data
{
    public function __construct(
        public string $audience,
        public ?int $batchKey = null,
        public ?string $message = null,
        public bool $confirmed = false,
    ) {}

    public static function rules(): array
    {
        return [
            'audience' => ['required', 'in:all,batch'],
            'batch_key' => ['nullable', 'required_if:audience,batch', 'integer', 'between:1900,2100'],
            'message' => ['nullable', 'string', 'max:1000'],
            'confirmed' => ['accepted'],
        ];
    }

    public static function messages(): array
    {
        return [
            'audience.in' => 'Choose all members or one batch.',
            'batch_key.required_if' => 'Choose the batch.',
            'confirmed.accepted' => 'Check the number of people it will go to, then confirm.',
        ];
    }

    public static function prepareForPipeline(array $properties): array
    {
        $message = trim((string) ($properties['message'] ?? ''));
        $properties['message'] = $message === '' ? null : $message;
        if (($properties['batch_key'] ?? '') === '') {
            $properties['batch_key'] = null;
        }

        return $properties;
    }

    /** The audience as logged: 'all' or 'batch:2005'. */
    public function audienceKey(): string
    {
        return $this->audience === 'batch' ? 'batch:'.$this->batchKey : 'all';
    }
}
