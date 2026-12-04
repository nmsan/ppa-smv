<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Why an event is called off. Ticket holders are sent this reason. */
#[MapInputName(SnakeCaseMapper::class)]
final class CancelEventRequest extends Data
{
    public function __construct(public string $reason) {}

    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }

    public static function messages(): array
    {
        return ['reason.required' => 'Say why the event is cancelled. Ticket holders are told.'];
    }
}
