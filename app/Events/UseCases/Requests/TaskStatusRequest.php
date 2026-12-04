<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Events\Entities\TaskStatus;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Where a task is now: to do, doing or done. Moving a done task back reopens it (the Undo after ticking). */
#[MapInputName(SnakeCaseMapper::class)]
final class TaskStatusRequest extends Data
{
    public function __construct(public TaskStatus $status) {}

    public static function rules(): array
    {
        return ['status' => ['required', Rule::enum(TaskStatus::class)]];
    }
}
