<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Data;

/** Everyone who should look after the event, by the email they sign in with. An empty list removes them all. */
final class AppointEventAdminsRequest extends Data
{
    /** @param  list<string>  $emails */
    public function __construct(public array $emails = []) {}

    public static function rules(): array
    {
        return [
            'emails' => ['sometimes', 'array', 'max:20'],
            'emails.*' => ['string', 'email', 'max:150'],
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        $emails = $properties['emails'] ?? [];
        $properties['emails'] = array_values(array_unique(array_filter(
            array_map(fn ($e) => mb_strtolower(trim((string) $e)), is_array($emails) ? $emails : [$emails]),
            fn (string $e) => $e !== '',
        )));

        return $properties;
    }
}
