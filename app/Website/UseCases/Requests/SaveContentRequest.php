<?php

declare(strict_types=1);

namespace App\Website\UseCases\Requests;

use Spatie\LaravelData\Data;

/**
 * The content typed into the editor. Its shape depends on the content type,
 * so the fields are checked against that type's schema by the interactor.
 */
final class SaveContentRequest extends Data
{
    /** @param  array<string, mixed>  $data */
    public function __construct(public array $data = []) {}

    public static function rules(): array
    {
        return ['data' => ['nullable', 'array']];
    }
}
